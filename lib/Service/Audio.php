<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Http\Sink;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * The recordings: from this server's disk where they are kept, and otherwise
 * from their source, kept as they are played.
 *
 * What is kept is the source's own file, whole. How much, the administrator
 * says; when that is full, what was played longest ago goes first.
 */
class Audio {
	private const APP = Application::APP_ID;
	/** Left free on the disk, whatever the administrator allows. */
	private const LEAVE_FREE = 1_000_000_000;

	private ICache $cache;

	public function __construct(
		private Disk $disk,
		private IAppConfig $config,
		private IClientService $http,
		ICacheFactory $caches,
	) {
		$this->cache = $caches->createDistributed('mihrab-source-');
	}

	/** Gigabytes of recordings to keep: 0 for none, -1 for no limit. */
	public function space(): int {
		return $this->config->getValueInt(self::APP, 'recordings_gb', 5);
	}

	public function setSpace(int $gigabytes): void {
		$this->config->setValueInt(self::APP, 'recordings_gb', max(-1, min(1000, $gigabytes)));
		$this->tidy(0);
	}

	private function path(Surah $surah): string {
		return $this->disk->dir('mihrab-quran/' . $surah->recitation->id) . sprintf('/%03d.mp3', $surah->number);
	}

	/** The kept file, or null. One of another size is a leftover from a file the source has replaced. */
	public function kept(Surah $surah): ?string {
		$path = $this->path($surah);
		if (!is_file($path)) {
			return null;
		}
		if (filesize($path) !== $surah->bytes) {
			@unlink($path);
			return null;
		}
		@touch($path); // the last time it was played
		return $path;
	}

	/** How large the source's file is now. Asked before a player is answered, so that it can still be told when nothing answers. */
	public function sizeAt(string $url): int {
		$known = $this->cache->get($url);
		if (is_int($known)) {
			return $known;
		}
		$response = $this->http->newClient()->get($url, [
			'headers' => ['Range' => 'bytes=0-0', 'Accept-Encoding' => 'identity'],
			'sink' => new Sink(fn (string $block): bool => strlen($block) < 1000), // should it send all of it instead
			'http_errors' => false,
			'connect_timeout' => 10,
			'timeout' => 20,
		]);
		if ($response->getStatusCode() !== 206 || preg_match('#^bytes 0-0/(\d+)$#', $response->getHeader('Content-Range'), $m) !== 1) {
			throw new MihrabException("The recording's source answered {$response->getStatusCode()}.", MihrabException::NOT_CONNECTED);
		}
		$this->cache->set($url, (int)$m[1], 600);
		return (int)$m[1];
	}

	/**
	 * The source's file from a byte to a byte, handed on block by block.
	 *
	 * @param \Closure(string): bool $take each block; false when no more is wanted
	 * @throws \Exception when it stops before the end, which `$take` returning false also does
	 */
	public function fetch(string $url, int $from, int $to, \Closure $take): void {
		$this->http->newClient()->get($url, [
			'headers' => ['Range' => "bytes=$from-$to", 'Accept-Encoding' => 'identity'],
			'sink' => new Sink($take),
			'on_headers' => function ($response) use ($from): void {
				// Before the first block: anything else than what was asked for would be sent on as sound.
				if ($response->getStatusCode() !== 206 || !str_starts_with($response->getHeaderLine('Content-Range'), "bytes $from-")) {
					throw new \RuntimeException('The source answered ' . $response->getStatusCode());
				}
			},
			'connect_timeout' => 10,
			// No limit on the whole: it goes at the player's pace. Two minutes without a byte is the end of it.
			'timeout' => 0,
			'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 120],
		]);
	}

	/** A new file to keep a recording in while it is played, or null where there is no room or nothing is to be kept. */
	public function begin(Surah $surah): ?string {
		if ($this->space() === 0 || !$this->tidy($surah->bytes)) {
			return null;
		}
		$dir = $this->disk->dir('mihrab-quran/' . $surah->recitation->id, true);
		return is_dir($dir) ? $dir . sprintf('/%03d.', $surah->number) . bin2hex(random_bytes(6)) . '.part' : null;
	}

	/** Puts a finished file in its place, if it is whole. */
	public function finish(Surah $surah, string $part): void {
		clearstatcache(true, $part);
		if (@filesize($part) !== $surah->bytes || !@rename($part, $this->path($surah))) {
			@unlink($part);
		}
	}

	/** @return array<string, array{int, int}> each kept file's size and when it was last played */
	private function files(): array {
		$files = [];
		foreach (glob($this->disk->dir('mihrab-quran') . '/*/*') ?: [] as $file) {
			if (str_ends_with($file, '.part')) {
				if (filemtime($file) < time() - 6 * 3600) {
					@unlink($file); // of a server that was stopped in the middle
				}
				continue;
			}
			$files[$file] = [(int)filesize($file), (int)filemtime($file)];
		}
		return $files;
	}

	public function used(): int {
		return (int)array_sum(array_column($this->files(), 0));
	}

	/** Makes room for so many bytes; false when there is not that much to be had. */
	private function tidy(int $needed): bool {
		$dir = $this->disk->dir('mihrab-quran', true);
		$space = $this->space();
		$limit = $space < 0 ? PHP_INT_MAX : $space * 1_000_000_000;
		if ($needed > $limit) {
			return false;
		}
		$files = $this->files();
		uasort($files, fn (array $a, array $b): int => $a[1] <=> $b[1]);
		$used = (int)array_sum(array_column($files, 0));
		foreach ($files as $file => [$size]) {
			if ($used + $needed <= $limit) {
				break;
			}
			if (@unlink($file)) {
				$used -= $size;
			}
		}
		$free = @disk_free_space($dir);
		return $free === false || $free > $needed + self::LEAVE_FREE;
	}
}
