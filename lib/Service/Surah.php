<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** One surah of one recitation: a track. */
class Surah {
	public function __construct(
		public readonly Recitation $recitation,
		public readonly int $number,
		public readonly string $name,
		public readonly float $seconds,
		/** The source's file: its size, and the byte its sound begins at after its own tag. */
		public readonly int $bytes,
		public readonly int $start,
		public readonly string $notice,
		public readonly string $url,
	) {
	}

	public function id(): string {
		return sprintf('%s-%03d', $this->recitation->id, $this->number);
	}

	public function kbps(): int {
		return (int)round(($this->bytes - $this->start) * 8 / $this->seconds / 1000);
	}
}
