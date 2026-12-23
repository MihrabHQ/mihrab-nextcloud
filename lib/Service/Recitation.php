<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** One whole recitation, an album of 114 surahs, as mihrab-cli's catalogue gives it. */
class Recitation {
	public function __construct(
		public readonly string $id,
		public readonly string $reciterId,
		public readonly string $reciter,
		public readonly string $reading,
		public readonly string $album,
		public readonly string $url,
		/** @var list<string> the surahs' names, in the listener's language */
		private readonly array $surahs,
		/** @var list<float> */
		private readonly array $seconds,
		/** @var list<int> */
		private readonly array $bytes,
		/** @var list<int> */
		private readonly array $starts,
		/** @var list<string> */
		private readonly array $notices,
		/** The same names in the other language, so that either finds it: Arabic for one who reads English, and the reverse. */
		public readonly string $alsoReciter = '',
		/** @var list<string> */
		private readonly array $alsoSurahs = [],
	) {
	}

	public function surah(int $number): Surah {
		$i = $number - 1;
		return new Surah(
			$this,
			$number,
			$this->surahs[$i],
			$this->seconds[$i],
			$this->bytes[$i],
			$this->starts[$i],
			$this->notices[$i],
			str_replace('{surah}', sprintf('%03d', $number), $this->url),
		);
	}

	/** Everything a surah is looked for by. */
	public function surahNames(int $number): string {
		return $this->surahs[$number - 1] . ' ' . ($this->alsoSurahs[$number - 1] ?? '');
	}

	public function seconds(): float {
		return array_sum($this->seconds);
	}

	/** Its cover, or the app's where it has none of its own. */
	public function cover(): string {
		$own = dirname(__DIR__, 2) . "/img/covers/{$this->id}.jpg";
		return is_file($own) ? $own : dirname($own) . '/mihrab.jpg';
	}
}
