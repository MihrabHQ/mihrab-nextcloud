<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\IL10N;

/**
 * The mihrab program on this machine: where it is, how it is put there and
 * how it is run.
 *
 * Which program is run is never set from a web page: `mihrab_program` is read
 * from config.php, and otherwise it is the one this app installed or one named
 * `mihrab` in the places programs are kept.
 */
class Program {
	private const RELEASES = 'https://github.com/MihrabHQ/mihrab-cli/releases/latest/download';
	private const DIRS = ['/usr/local/bin', '/usr/bin', '/opt/mihrab', '/opt/homebrew/bin', '/snap/bin'];
	private const MAX_OUTPUT = 4_000_000;

	public function __construct(
		private IConfig $config,
		private IClientService $http,
		private IL10N $l,
	) {
	}

	/** The app's own directory on this machine's disk. Not IAppData: with object storage, that is not a disk. */
	private function dir(): string {
		$data = rtrim($this->config->getSystemValueString('datadirectory', \OC::$SERVERROOT . '/data'), '/');
		return $data . '/appdata_' . $this->config->getSystemValueString('instanceid') . '/mihrab-cli';
	}

	private function installedPath(): string {
		return $this->dir() . '/mihrab';
	}

	public function path(): ?string {
		$set = $this->config->getSystemValueString('mihrab_program');
		if ($set !== '') {
			return $set;
		}
		$own = $this->installedPath();
		if (@is_file($own)) {
			return $own;
		}
		foreach (self::DIRS as $dir) {
			if (@is_file("$dir/mihrab") && @is_executable("$dir/mihrab")) {
				return "$dir/mihrab";
			}
		}
		return null;
	}

	public function installedByApp(): bool {
		return $this->path() === $this->installedPath();
	}

	/** Why a program cannot be run here at all, or null. */
	public function obstacle(): ?string {
		$disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
		if (!function_exists('proc_open') || in_array('proc_open', $disabled, true)) {
			return $this->l->t('PHP is not allowed to start programs here (proc_open is disabled). Use a Mihrab server instead.');
		}
		return null;
	}

	/** The name of the released program for this machine, or null when there is none. */
	public static function assetFor(string $os, string $machine, bool $musl): ?string {
		$arch = match (strtolower($machine)) {
			'x86_64', 'amd64' => 'x64',
			'aarch64', 'arm64' => 'arm64',
			default => null,
		};
		if ($arch === null) {
			return null;
		}
		return match ($os) {
			'Linux' => "mihrab-linux-$arch" . ($musl ? '-musl' : ''),
			'Darwin' => "mihrab-darwin-$arch",
			default => null,
		};
	}

	public function asset(): ?string {
		// Alpine, which Nextcloud All-in-One and the `fpm-alpine` images are, has another C library.
		$glibc = (@glob('/lib*/ld-linux*') ?: []) !== [];
		$musl = (@glob('/lib/ld-musl-*') ?: []) !== [];
		return self::assetFor(PHP_OS_FAMILY, php_uname('m'), $musl && !$glibc);
	}

	/**
	 * Downloads the released program for this machine, holds it to the
	 * release's checksum, sees that it runs, and only then puts it in place.
	 *
	 * @return string its version
	 */
	public function install(): string {
		$fail = fn (string $why) => new MihrabException($why, MihrabException::NOT_CONNECTED);
		if (($why = $this->obstacle()) !== null) {
			throw $fail($why);
		}
		$asset = $this->asset();
		if ($asset === null) {
			throw $fail($this->l->t('There is no Mihrab program for this kind of machine (%s). Use a Mihrab server instead.', [PHP_OS_FAMILY . ' ' . php_uname('m')]));
		}
		$base = rtrim($this->config->getSystemValueString('mihrab_release_url', self::RELEASES), '/');
		$dir = $this->dir();
		if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
			throw $fail($this->l->t('Could not write to %s.', [$dir]));
		}
		$new = $dir . '/new-' . bin2hex(random_bytes(6));
		try {
			$client = $this->http->newClient();
			// allow_local_address: a mirror of the releases, named in config.php, for a server without the internet.
			$options = ['timeout' => 600, 'nextcloud' => ['allow_local_address' => $base !== self::RELEASES]];
			$sums = (string)$client->get("$base/SHA256SUMS.txt", $options)->getBody();
			if (preg_match('/^([0-9a-f]{64}) [ *]' . preg_quote($asset, '/') . '$/m', $sums, $m) !== 1) {
				throw $fail($this->l->t('The release has no %s.', [$asset]));
			}
			$client->get("$base/$asset", $options + ['sink' => $new]);
			if (!hash_equals($m[1], (string)hash_file('sha256', $new))) {
				throw $fail($this->l->t('The download is not whole: its checksum is not the one in the release.'));
			}
			chmod($new, 0750);
			$version = $this->versionOf($new);
			if (!rename($new, $this->installedPath())) {
				throw $fail($this->l->t('Could not write to %s.', [$dir]));
			}
			return $version;
		} catch (MihrabException $e) {
			throw $e;
		} catch (\Exception $e) {
			$status = $e->getCode() === 404 ? $this->l->t('there is no released version yet') : (new \ReflectionClass($e))->getShortName();
			throw new MihrabException($this->l->t('Could not download Mihrab from %1$s: %2$s', [$base, $status]), MihrabException::NOT_CONNECTED, $e);
		} finally {
			if (is_file($new)) {
				@unlink($new);
			}
		}
	}

	public function version(): string {
		return $this->versionOf($this->pathOrThrow());
	}

	private function versionOf(string $path): string {
		$version = trim($this->start($path, ['--version'], 20));
		if (preg_match('/^\d+\.\d+\.\d+/', $version) !== 1) {
			throw new MihrabException($this->l->t('%s is not Mihrab.', [$path]), MihrabException::NOT_CONNECTED);
		}
		return $version;
	}

	private function pathOrThrow(): string {
		return $this->path() ?? throw new MihrabException($this->l->t('Mihrab is not on this machine.'), MihrabException::NOT_CONNECTED);
	}

	/** @param list<string> $args */
	public function run(array $args, int $timeout = 30): string {
		return $this->start($this->pathOrThrow(), $args, $timeout);
	}

	/**
	 * Without a shell: the arguments are handed over one by one, so nothing in
	 * a place's name can be read as a command. Without this server's
	 * environment, which on many installations holds its passwords.
	 *
	 * @param list<string> $args
	 */
	private function start(string $path, array $args, int $timeout): string {
		if (($why = $this->obstacle()) !== null) {
			throw new MihrabException($why, MihrabException::NOT_CONNECTED);
		}
		$dir = $this->dir();
		if (!is_dir($dir)) {
			@mkdir($dir, 0750, true);
		}
		$env = [
			// An npm-installed mihrab asks for `node`, which is often beside it.
			'PATH' => dirname($path) . ':/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
			'HOME' => $dir,
			'XDG_CONFIG_HOME' => "$dir/config",
			'XDG_CACHE_HOME' => "$dir/cache",
			'TMPDIR' => sys_get_temp_dir(),
			'LANG' => 'C.UTF-8',
			'NO_COLOR' => '1',
		];
		$process = @proc_open([$path, ...$args], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, is_dir($dir) ? $dir : null, $env);
		if (!is_resource($process)) {
			throw new MihrabException($this->l->t('%s could not be started.', [$path]), MihrabException::NOT_CONNECTED);
		}
		$out = [1 => '', 2 => ''];
		$open = [1 => $pipes[1], 2 => $pipes[2]];
		$end = microtime(true) + $timeout;
		$stopped = false;
		while ($open !== []) {
			$left = $end - microtime(true);
			$read = $open;
			$write = $except = null;
			if ($left <= 0 || strlen($out[1]) > self::MAX_OUTPUT || @stream_select($read, $write, $except, (int)$left, (int)(fmod($left, 1) * 1e6)) === false) {
				$stopped = true;
				proc_terminate($process, 9);
				break;
			}
			foreach ($read as $i => $pipe) {
				$chunk = fread($pipe, 65536);
				if ($chunk === false || ($chunk === '' && feof($pipe))) {
					unset($open[$i]);
				} else {
					$out[$i] .= $chunk;
				}
			}
		}
		$exit = -1;
		while (!$stopped) {
			$status = proc_get_status($process);
			if (!$status['running']) {
				$exit = $status['exitcode'];
				break;
			}
			usleep(2000);
		}
		foreach ($pipes as $pipe) {
			fclose($pipe);
		}
		proc_close($process);

		if ($stopped) {
			throw new MihrabException($this->l->t('Mihrab did not answer in %d seconds.', [$timeout]), MihrabException::NOT_CONNECTED);
		}
		if ($exit === 0) {
			return $out[1];
		}
		$error = trim($out[2]);
		if (str_starts_with($error, 'mihrab: ')) {
			throw new MihrabException(substr($error, 8), MihrabException::REFUSED);
		}
		throw new MihrabException(
			$this->l->t('%1$s does not run here: %2$s', [$path, $error !== '' ? mb_substr($error, 0, 300) : "exit $exit"]),
			MihrabException::NOT_CONNECTED,
		);
	}
}
