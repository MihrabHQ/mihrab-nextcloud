<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/**
 * The sound of MP3 files, frame by frame, written to one file: without their
 * tags, and one after the other where a surah comes as a file for each ayah.
 *
 * Nothing is decoded or encoded again. Every frame says how long it is and
 * how much it plays, so what comes out has an exact length too.
 */
class Sound {
	private const KBPS_1 = [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320];
	private const KBPS_2 = [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
	private const CHUNK = 1 << 20;

	private int $bytes = 0;
	private int $samples = 0;
	private int $rate = 0;

	/** @param resource $out */
	public function __construct(
		private $out,
	) {
	}

	public function bytes(): int {
		return $this->bytes;
	}

	public function seconds(): float {
		return $this->rate > 0 ? round($this->samples / $this->rate, 2) : 0.0;
	}

	/** What a frame's four bytes say, or null where no frame begins: its length, sample rate, samples, and the size of its side information. */
	private static function frame(string $b, int $at): ?array {
		if (!isset($b[$at + 3]) || $b[$at] !== "\xff") {
			return null;
		}
		$h1 = ord($b[$at + 1]);
		$h2 = ord($b[$at + 2]);
		$version = ($h1 >> 3) & 3; // 3 is MPEG 1, 2 is MPEG 2, 0 is MPEG 2.5
		$rate = ($h2 >> 2) & 3;
		$kbps = $h2 >> 4;
		if (($h1 & 0xe6) !== 0xe2 || $version === 1 || $rate === 3 || $kbps === 0 || $kbps === 15) {
			return null;
		}
		$first = $version === 3;
		$hertz = [44100, 48000, 32000][$rate] >> ($first ? 0 : ($version === 2 ? 1 : 2));
		$mono = ord($b[$at + 3]) >> 6 === 3;
		return [
			intdiv(($first ? 144000 : 72000) * ($first ? self::KBPS_1 : self::KBPS_2)[$kbps], $hertz) + (($h2 >> 1) & 1),
			$hertz,
			$first ? 1152 : 576,
			($h1 & 1 ? 4 : 6) + ($first ? ($mono ? 17 : 32) : ($mono ? 9 : 17)),
		];
	}

	/** Whether this first frame needs sound from before it, which was in the file this one was cut from. */
	private static function leansBack(string $b, int $at): bool {
		$side = $at + (ord($b[$at + 1]) & 1 ? 4 : 6);
		$first = (ord($b[$at + 1]) >> 3 & 3) === 3;
		return ord($b[$side]) !== 0 || ($first && ord($b[$side + 1]) >> 7 !== 0);
	}

	/**
	 * Adds a file's sound.
	 *
	 * @param resource $in
	 * @throws \UnexpectedValueException when there is none, or it cannot follow what is there already
	 * @throws \RuntimeException when it cannot be written
	 */
	public function add($in): void {
		$buffer = '';
		$at = 0;
		$more = function () use (&$buffer, &$at, $in): bool {
			$block = fread($in, self::CHUNK);
			if ($block === false || $block === '') {
				return false;
			}
			$buffer = substr($buffer, $at) . $block;
			$at = 0;
			return true;
		};
		$joined = $this->bytes > 0;
		$synced = false;
		$frames = 0;
		$leaning = 0;
		$run = 0; // where in the buffer the sound not yet written begins
		$length = 0;
		$write = function () use (&$buffer, &$run, &$length): void {
			if ($length > 0 && fwrite($this->out, substr($buffer, $run, $length)) !== $length) {
				throw new \RuntimeException('The disk is full.');
			}
			$this->bytes += $length;
			$length = 0;
		};

		while (true) {
			if (strlen($buffer) - $at < 6000) {
				$write();
				$more(); // at the end there is less, and that is looked at too
			}
			$left = strlen($buffer) - $at;
			if ($left < 4) {
				break;
			}
			if (!$synced && substr($buffer, $at, 3) === 'ID3' && $left > 10) {
				$skip = 10 + (ord($buffer[$at + 6]) << 21 | ord($buffer[$at + 7]) << 14 | ord($buffer[$at + 8]) << 7 | ord($buffer[$at + 9]));
				while ($skip > strlen($buffer) - $at) {
					$skip -= strlen($buffer) - $at;
					$at = strlen($buffer);
					if (!$more()) {
						break 2;
					}
				}
				$at += $skip;
				continue;
			}
			$frame = self::frame($buffer, $at);
			// Out of step, a frame is one only when another follows it.
			if ($frame !== null && !$synced) {
				$next = self::frame($buffer, $at + $frame[0]);
				$frame = ($next !== null && $next[1] === $frame[1]) || $left === $frame[0] ? $frame : null;
			}
			if ($frame === null || $left < $frame[0]) {
				$write();
				$synced = false;
				$at++;
				continue;
			}
			$synced = true;
			[$size, $hertz, $samples, $side] = $frame;
			// The first frame may be silent, and say of the file it is in how long it is.
			$isNote = $frames === 0 && (in_array(substr($buffer, $at + $side, 4), ['Xing', 'Info'], true) || substr($buffer, $at + 36, 4) === 'VBRI');
			// Of a file cut from a longer one, the first frames can need sound that is not there. A player leaves them
			// out; after another file it would take that file's sound for it.
			$isCut = $joined && $frames === 0 && $leaning < 12 && !$isNote && self::leansBack($buffer, $at);
			if ($isNote || $isCut) {
				$leaning += $isCut ? 1 : 0;
				$write();
				$at += $size;
				continue;
			}
			if ($this->rate === 0) {
				$this->rate = $hertz;
			} elseif ($this->rate !== $hertz) {
				// Many players would leave these out, and with them an ayah.
				throw new \UnexpectedValueException("Files of $this->rate and $hertz Hz cannot be one.");
			}
			if ($length === 0) {
				$run = $at;
			}
			$length += $size;
			$this->samples += $samples;
			$frames++;
			$at += $size;
		}
		$write();
		if ($frames === 0) {
			throw new \UnexpectedValueException('There is no sound in it.');
		}
	}
}
