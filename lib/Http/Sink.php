<?php

declare(strict_types=1);

namespace OCA\Mihrab\Http;

use Psr\Http\Message\StreamInterface;

/**
 * Where Nextcloud's HTTP client writes what it fetches, block by block as it
 * comes: straight on to somebody else. (Its `stream` option is no help: the
 * client fetches the whole file before it gives the first byte, and a surah
 * is up to 270 MB.)
 *
 * @internal
 */
class Sink implements StreamInterface {
	private int $written = 0;

	/** @param \Closure(string): bool $take false to stop the fetching */
	public function __construct(
		private \Closure $take,
	) {
	}

	/** Fewer bytes than were given is how curl is told to stop. */
	public function write($string): int {
		if (!($this->take)($string)) {
			return 0;
		}
		$this->written += strlen($string);
		return strlen($string);
	}

	public function isWritable(): bool {
		return true;
	}

	public function tell(): int {
		return $this->written;
	}

	public function getSize(): ?int {
		return null;
	}

	public function eof(): bool {
		return true;
	}

	public function isSeekable(): bool {
		return false;
	}

	public function isReadable(): bool {
		return false;
	}

	public function read($length): string {
		return '';
	}

	public function getContents(): string {
		return '';
	}

	public function __toString(): string {
		return '';
	}

	public function seek($offset, $whence = SEEK_SET): void {
		throw new \RuntimeException('This only goes forward.');
	}

	public function rewind(): void {
		$this->seek(0);
	}

	public function close(): void {
	}

	public function detach() {
		return null;
	}

	public function getMetadata($key = null) {
		return $key === null ? [] : null;
	}
}
