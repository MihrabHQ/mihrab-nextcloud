<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** One recitation, an album: from mihrab-cli's catalogue, with the exact files once they are on this server. */
class Recitation {
	/** @var array<int, array{float, int}> by surah: its seconds and bytes, of what is on this server */
	private array $files = [];
	/** The name it has as a playlist, where the listener has reciters as playlists; otherwise null, and it is an album of its reciter's. */
	private ?string $list = null;
	/** The one artist everything is by then. */
	private string $quran = '';

	public function __construct(
		public readonly string $id,
		public readonly string $reciterId,
		public readonly string $reciter,
		/** The reading, and the style where it is not the ordinary one: "Hafs an Asim, Mujawwad". */
		public readonly string $reading,
		private readonly string $album,
		/** The source's name and address, to say where it is from. */
		public readonly string $source,
		/** `{surah}` is the number in three digits. */
		private readonly string $url,
		/** Whether the source has a file for each ayah, a ZIP of them for each surah. */
		public readonly bool $joined,
		/** @var list<int> the surahs there are: all, but for a recording that lacks one */
		public readonly array $numbers,
		/** @var list<string> the surahs' names, in the listener's language */
		private readonly array $surahs,
		/** @var list<int> the source's sizes, to know how much room it needs */
		private readonly array $sizes,
		/** @var ?list<float> the lengths to expect, or null where only the files say */
		private readonly ?array $lengths,
		/** @var list<string> */
		private readonly array $notices,
		/** The same names in the other language, so that either finds it: Arabic for one who reads English, and the reverse. */
		public readonly string $also = '',
		/** @var list<string> */
		private readonly array $alsoSurahs = [],
	) {
	}

	/** @param array<int, array{float, int}> $files */
	public function with(array $files): self {
		$this->files = $files;
		return $this;
	}

	/** As a playlist of this name, by the one artist: a player makes its list of artists from every track it is given, so the reciter is in none of them. */
	public function asPlaylist(string $name, string $quran): self {
		$this->list = $name;
		$this->quran = $quran;
		return $this;
	}

	public function isPlaylist(): bool {
		return $this->list !== null;
	}

	/** Who it is by, to a player. */
	public function artist(): string {
		return $this->list === null ? $this->reciter : $this->quran;
	}

	public function artistId(): string {
		return $this->list === null ? $this->reciterId : 'quran';
	}

	public function album(): string {
		return $this->list ?? $this->album;
	}

	public function surah(int $number): Surah {
		[$seconds, $bytes] = $this->files[$number] ?? [0.0, 0];
		return new Surah($this, $number, $this->surahs[$number - 1], $seconds, $bytes, $this->notices[$number - 1] ?? '', $this->urlOf($number));
	}

	public function urlOf(int $number): string {
		return str_replace('{surah}', sprintf('%03d', $number), $this->url);
	}

	/** What the source's file is said to be, in bytes. */
	public function sizeAtSource(int $number): int {
		return $this->sizes[$number - 1];
	}

	/** How long a surah is to be, or null. */
	public function expected(int $number): ?float {
		return $this->lengths[$number - 1] ?? null;
	}

	/** Everything it is looked for by. */
	public function names(): string {
		return "$this->reciter $this->reading $this->album $this->also";
	}

	/** Everything a surah is looked for by. */
	public function surahNames(int $number): string {
		return $this->surahs[$number - 1] . ' ' . ($this->alsoSurahs[$number - 1] ?? '');
	}

	public function seconds(): float {
		return array_sum(array_column($this->files, 0));
	}

	/** How much room all of it takes. */
	public function size(): int {
		return array_sum(array_map($this->sizeAtSource(...), $this->numbers));
	}

	/** Its cover, or the app's where it has none of its own. */
	public function cover(): string {
		$own = dirname(__DIR__, 2) . "/img/covers/{$this->id}.jpg";
		return is_file($own) ? $own : dirname($own) . '/mihrab.jpg';
	}
}
