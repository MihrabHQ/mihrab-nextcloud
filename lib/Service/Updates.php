<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Newer versions, of this app and of mihrab-cli, and putting this app's in
 * place. GitHub is asked when an administrator says so, or once a week where
 * they have chosen that (`SyncJob`); what it said is kept.
 *
 * AN APP FROM NEXTCLOUD'S APP STORE IS NOT TOUCHED: Nextcloud updates it
 * itself, and tells of it. That one carries a signature, by which it is known.
 */
class Updates {
	private const APP = Application::APP_ID;
	/** How a server is updated, on each platform. */
	public const HOW = 'https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#update';
	private const RELEASES = 'https://github.com/MihrabHQ/%s/releases';

	public function __construct(
		private IAppConfig $config,
		private IAppManager $apps,
		private IClientService $http,
		private ITimeFactory $time,
		private Disk $disk,
		private IL10N $l,
	) {
	}

	/** Asks GitHub for the newest version of both. */
	public function look(): void {
		$this->config->setValueArray(self::APP, 'newest', [
			'app' => $this->fromStore() ? '' : $this->latest('mihrab-nextcloud'),
			'mihrab' => $this->latest('mihrab-cli'),
			'at' => $this->time->getTime(),
		]);
	}

	/** When it was last asked, or 0. */
	public function lookedAt(): int {
		return (int)($this->config->getValueArray(self::APP, 'newest')['at'] ?? 0);
	}

	/** The newest version of `app` or `mihrab`, where it was newer than this one when it was last asked; otherwise null. */
	public function newerThan(string $what, string $version): ?string {
		$newest = (string)($this->config->getValueArray(self::APP, 'newest')[$what] ?? '');
		return $newest !== '' && version_compare($newest, $version, '>') ? $newest : null;
	}

	public function appVersion(): string {
		return $this->apps->getAppVersion(self::APP);
	}

	/** A newer version of this app, or null. */
	public function app(): ?string {
		return $this->fromStore() ? null : $this->newerThan('app', $this->appVersion());
	}

	private function dir(): string {
		return rtrim($this->apps->getAppPath(self::APP), '/');
	}

	public function fromStore(): bool {
		return is_file($this->dir() . '/appinfo/signature.json');
	}

	/** Why this app cannot be updated from here, or null. */
	public function obstacle(): ?string {
		$dir = $this->dir();
		return match (true) {
			$this->fromStore() => $this->l->t('Nextcloud updates this app itself, under Apps.'),
			is_link($dir), file_exists("$dir/.git") => $this->l->t('The app is a checkout of its source here. Update it there.'),
			!class_exists(\PharData::class) => $this->l->t('PHP cannot unpack the release here (the phar extension is missing).'),
			!is_writable(dirname($dir)), !is_writable($dir) => $this->l->t('Nextcloud may not write to %s, where the app is.', [dirname($dir)]),
			default => null,
		};
	}

	/**
	 * Puts the newest release of this app in the place of this one: held to
	 * the release's checksum, unpacked beside it, and changed over in one
	 * step. When Nextcloud does not take it, the old one is put back.
	 *
	 * After this the app's files on the disk are the new ones, while this
	 * request is still the old: whoever calls it does nothing more than answer.
	 *
	 * @return string its version
	 */
	public function updateApp(): string {
		if (($why = $this->obstacle()) !== null) {
			throw $this->fail($why);
		}
		$version = $this->latest('mihrab-nextcloud');
		if (version_compare($version, $this->appVersion(), '<=')) {
			return $this->appVersion();
		}
		$lock = @fopen($this->disk->dir('mihrab-update', true) . '/lock', 'cb');
		if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
			throw $this->fail($this->l->t('It is being updated already.'));
		}
		@set_time_limit(600);
		ignore_user_abort(true);
		$dir = $this->dir();
		// Beside the app, to be on the same disk. Nextcloud passes over a name that begins with a dot.
		$beside = dirname($dir) . '/.mihrab-' . bin2hex(random_bytes(6));
		try {
			if (!@mkdir($beside, 0750)) {
				throw $this->fail($this->l->t('Could not write to %s.', [dirname($dir)]));
			}
			$new = $this->unpack($version, $beside);
			if (!@rename($dir, "$beside/old")) {
				throw $this->fail($this->l->t('Could not write to %s.', [$dir]));
			}
			if (!@rename($new, $dir)) {
				rename("$beside/old", $dir);
				throw $this->fail($this->l->t('Could not write to %s.', [$dir]));
			}
			self::forgetOldCode();
			try {
				$this->apps->upgradeApp(self::APP);
			} catch (\Throwable $e) {
				rename($dir, "$beside/refused");
				rename("$beside/old", $dir);
				self::forgetOldCode();
				throw $this->fail($this->l->t('Nextcloud did not take version %1$s, and the one before is back: %2$s', [$version, $e->getMessage()]), $e);
			}
			return $version;
		} finally {
			self::remove($beside);
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/** @return string the folder of the new version */
	private function unpack(string $version, string $beside): string {
		$base = sprintf(self::RELEASES, 'mihrab-nextcloud') . "/download/v$version";
		try {
			$client = $this->http->newClient();
			$sums = (string)$client->get("$base/SHA256SUMS.txt", ['timeout' => 60])->getBody();
			$client->get("$base/mihrab.tar.gz", ['timeout' => 300, 'sink' => "$beside/mihrab.tar.gz"]);
		} catch (\Exception $e) {
			throw $this->fail($this->l->t('Could not download Mihrab from %1$s: %2$s', [$base, (new \ReflectionClass($e))->getShortName()]), $e);
		}
		if (preg_match('/^([0-9a-f]{64}) [ *]mihrab\.tar\.gz$/m', $sums, $m) !== 1 || !hash_equals($m[1], (string)hash_file('sha256', "$beside/mihrab.tar.gz"))) {
			throw $this->fail($this->l->t('The download is not whole: its checksum is not the one in the release.'));
		}
		try {
			(new \PharData("$beside/mihrab.tar.gz"))->extractTo("$beside/new");
		} catch (\Exception $e) {
			throw $this->fail($this->l->t('What was downloaded cannot be unpacked.'), $e);
		}
		$info = @simplexml_load_string((string)@file_get_contents("$beside/new/mihrab/appinfo/info.xml"));
		if ($info === false || (string)$info->id !== self::APP || (string)$info->version !== $version) {
			throw $this->fail($this->l->t('What was downloaded cannot be unpacked.'));
		}
		return "$beside/new/mihrab";
	}

	/** PHP keeps compiled files in memory, by their names, and those are the same. */
	private static function forgetOldCode(): void {
		clearstatcache(true);
		if (function_exists('opcache_reset')) {
			@opcache_reset();
		}
	}

	private static function remove(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}
		$all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($all as $file) {
			$file->isDir() && !$file->isLink() ? @rmdir((string)$file) : @unlink((string)$file);
		}
		@rmdir($dir);
	}

	/** By where GitHub sends one who asks for the latest release: that is not counted against anybody, as its API is. */
	private function latest(string $repo): string {
		$url = sprintf(self::RELEASES, $repo) . '/latest';
		try {
			$to = $this->http->newClient()->get($url, ['timeout' => 20, 'allow_redirects' => false, 'http_errors' => false])->getHeader('Location');
		} catch (\Exception $e) {
			throw $this->fail($this->l->t('GitHub could not be asked for the newest version.'), $e);
		}
		if (preg_match('#/releases/tag/v(\d+\.\d+\.\d+)$#', $to, $m) !== 1) {
			throw $this->fail($this->l->t('GitHub could not be asked for the newest version.'));
		}
		return $m[1];
	}

	private function fail(string $why, ?\Throwable $because = null): MihrabException {
		return new MihrabException($why, MihrabException::NOT_CONNECTED, $because);
	}
}
