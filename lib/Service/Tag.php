<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/**
 * The tag at the head of a surah's file, ID3v2.3, which every player reads.
 *
 * The files carry tags from their source, and those do not agree with each
 * other: one reciter's surahs are of differently named albums, by artists
 * spelt three ways, with four pictures. A player that reads the file and not
 * the server would show one recitation as several. So the source's tag is
 * left out and this one is sent in its place; what the source says of
 * copyright, and where the recording is from, is kept in it.
 */
class Tag {
	public static function for(Surah $surah): string {
		$r = $surah->recitation;
		$frames = self::text('TIT2', $surah->name)
			. self::text('TPE1', $r->artist())
			. self::text('TPE2', $r->artist())
			. self::text('TALB', $r->album())
			. self::text('TRCK', $surah->number . '/114')
			. self::text('TCON', 'Quran')
			. self::text('TLAN', 'ara')
			. self::text('TLEN', (string)(int)round($surah->seconds * 1000))
			. ($surah->notice !== '' ? self::text('TCOP', $surah->notice) : '')
			. self::frame('WOAF', $surah->url)
			. self::frame('APIC', "\0image/jpeg\0\x03\0" . file_get_contents($r->cover()));
		return "ID3\x03\0\0" . self::synchsafe(strlen($frames)) . $frames;
	}

	/** Its length without making it: a list of a thousand tracks says how long each file is. */
	public static function length(Surah $surah): int {
		$r = $surah->recitation;
		$texts = [$surah->name, $r->artist(), $r->artist(), $r->album(), $surah->number . '/114', 'Quran', 'ara', (string)(int)round($surah->seconds * 1000)];
		if ($surah->notice !== '') {
			$texts[] = $surah->notice;
		}
		$length = 10 + 10 + strlen($surah->url) + 10 + 14 + filesize($r->cover());
		foreach ($texts as $text) {
			$length += 10 + strlen(self::encoded($text));
		}
		return $length;
	}

	/** Latin-1 where that is enough, and otherwise UTF-16 with its mark: the two that version 2.3 has. */
	private static function encoded(string $text): string {
		return preg_match('/^[\x20-\x7e]*$/', $text) === 1
			? "\0" . $text
			: "\x01\xff\xfe" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
	}

	private static function text(string $id, string $text): string {
		return self::frame($id, self::encoded($text));
	}

	private static function frame(string $id, string $body): string {
		return $id . pack('N', strlen($body)) . "\0\0" . $body;
	}

	private static function synchsafe(int $n): string {
		return chr(($n >> 21) & 0x7f) . chr(($n >> 14) & 0x7f) . chr(($n >> 7) & 0x7f) . chr($n & 0x7f);
	}
}
