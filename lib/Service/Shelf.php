<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/**
 * The recordings on this server: `mihrab-quran/<recitation>/NNN.mp3`, the
 * sound alone, and beside them `index.json` with each one's length and size.
 */
class Shelf {
	public const DIR = 'mihrab-quran';

	/** @var array<string, array<int, array{float, int}>> */
	private array $read = [];

	public function __construct(
		private Disk $disk,
	) {
	}

	public function dir(string $id = '', bool $make = false): string {
		return $this->disk->dir(self::DIR . ($id === '' ? '' : "/$id"), $make);
	}

	public function path(string $id, int $number): string {
		return $this->dir($id) . sprintf('/%03d.mp3', $number);
	}

	/** @return array<int, array{float, int}> seconds and bytes, by surah */
	public function files(string $id): array {
		if (!isset($this->read[$id])) {
			$index = @file_get_contents($this->dir($id) . '/index.json');
			$files = [];
			foreach (is_string($index) ? (array)json_decode($index, true) : [] as $number => $file) {
				if (is_int($number) && is_array($file) && count($file) === 2) {
					$files[$number] = [(float)$file[0], (int)$file[1]];
				}
			}
			$this->read[$id] = $files;
		}
		return $this->read[$id];
	}

	/** Whether all of it is here, so that a player may have it. */
	public function has(Recitation $r): bool {
		return array_diff($r->numbers, array_keys($this->files($r->id))) === [];
	}

	/** Its file, or null when it is not as it was put here; then it is downloaded again. */
	public function file(Surah $surah): ?string {
		$path = $this->path($surah->recitation->id, $surah->number);
		if ($surah->bytes > 0 && @filesize($path) === $surah->bytes) {
			return $path;
		}
		$this->write($surah->recitation->id, $surah->number, null);
		return null;
	}

	/** Puts a finished file in its place. */
	public function put(string $id, int $number, string $finished, float $seconds, int $bytes): void {
		if (!@rename($finished, $this->path($id, $number))) {
			throw new MihrabException('It could not be put in its place on this server\'s disk.', MihrabException::NOT_CONNECTED);
		}
		$this->write($id, $number, [$seconds, $bytes]);
	}

	/** @param ?array{float, int} $file */
	private function write(string $id, int $number, ?array $file): void {
		unset($this->read[$id]);
		$files = $this->files($id);
		if ($file === null) {
			unset($files[$number]);
		} else {
			$files[$number] = $file;
		}
		ksort($files);
		$index = $this->dir($id) . '/index.json';
		$new = $index . '.' . bin2hex(random_bytes(4));
		if (@file_put_contents($new, json_encode((object)$files)) === false || !@rename($new, $index)) {
			@unlink($new);
		}
		$this->read[$id] = $files;
	}

	public function remove(string $id): void {
		foreach (glob($this->dir($id) . '/*') ?: [] as $file) {
			@unlink($file);
		}
		@rmdir($this->dir($id));
		unset($this->read[$id]);
	}

	/** @return list<string> every recitation with something here, begun or whole; the one changed longest ago first */
	public function ids(): array {
		$ids = [];
		foreach (glob($this->dir() . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
			$ids[basename($dir)] = (int)filemtime($dir);
		}
		asort($ids);
		return array_map('strval', array_keys($ids));
	}

	/** Bytes on the disk: of one recitation, or of them all. */
	public function used(string $id = '*'): int {
		return (int)array_sum(array_map(fn (string $f): int => (int)@filesize($f), glob($this->dir() . "/$id/*") ?: []));
	}

	/** Bytes of a file that is not whole yet. */
	public function begun(string $id): int {
		return (int)array_sum(array_map('filesize', glob($this->dir($id) . '/*.part') ?: []));
	}

	public function free(): float {
		$free = @disk_free_space($this->dir('', true));
		return $free === false ? INF : $free;
	}
}
