<?php

declare(strict_types=1);

namespace OCA\Mihrab\Http;

use OCA\Mihrab\Service\Audio;
use OCA\Mihrab\Service\Surah;
use OCA\Mihrab\Service\Tag;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * A surah as a file: this app's tag, and after it the source's sound without
 * the source's own tag. To the player it is one file with one length, that
 * can be asked for from any byte of it.
 *
 * It goes out as fast as it is taken. Nothing is held but one block at a
 * time: al-Baqarah is up to 270 MB.
 *
 * @template-extends Response<int, array<string, mixed>>
 */
class AudioResponse extends Response implements ICallbackResponse {
	private const BLOCK = 65536;

	private string $tag;
	private int $start;
	private int $size;
	private int $from = 0;
	private int $to;
	private ?string $kept;

	/** @throws \OCA\Mihrab\Service\MihrabException when the source does not answer: before anything is sent */
	public function __construct(
		private Audio $audio,
		private Surah $surah,
		string $range,
		private bool $head,
		bool $download = false,
	) {
		parent::__construct();
		$this->tag = Tag::for($surah);
		$this->start = $surah->start;
		$this->size = $surah->bytes;
		$this->kept = $audio->kept($surah);
		$whole = strlen($this->tag) + $this->size - $this->start;
		$satisfiable = $this->read($range, $whole);

		if ($satisfiable && $this->kept === null) {
			$there = $audio->sizeAt($surah->url);
			if ($there !== $this->size) {
				// The source has replaced the file since the catalogue was made: where its sound begins is not known
				// any more, so it is sent as it is, tag and all.
				$this->tag = '';
				$this->start = 0;
				$this->size = $whole = $there;
				$satisfiable = $this->read($range, $whole);
			}
		}

		$this->addHeader('Accept-Ranges', 'bytes');
		$this->addHeader('X-Accel-Buffering', 'no');
		$this->addHeader('Cache-Control', 'private, max-age=86400');
		if (!$satisfiable) {
			$this->setStatus(Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
			$this->addHeader('Content-Range', "bytes */$whole");
			return;
		}
		$this->addHeader('Content-Type', 'audio/mpeg');
		$this->addHeader('Content-Length', (string)($this->to - $this->from + 1));
		if ($range !== '') {
			$this->setStatus(Http::STATUS_PARTIAL_CONTENT);
			$this->addHeader('Content-Range', "bytes {$this->from}-{$this->to}/$whole");
		}
		if ($download) {
			$name = sprintf('%03d %s.mp3', $surah->number, $surah->name);
			$this->addHeader('Content-Disposition', "attachment; filename=\"" . sprintf('%03d.mp3', $surah->number) . "\"; filename*=UTF-8''" . rawurlencode($name));
		}
	}

	/** Reads "bytes=100-", "bytes=100-199" or "bytes=-500"; anything else is the whole. False when it is past the end. */
	private function read(string $range, int $whole): bool {
		$this->from = 0;
		$this->to = $whole - 1;
		if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m) !== 1 || ($m[1] === '' && $m[2] === '')) {
			return true;
		}
		if ($m[1] === '') {
			$this->from = max(0, $whole - (int)$m[2]);
			return (int)$m[2] > 0;
		}
		$this->from = (int)$m[1];
		$this->to = $m[2] === '' ? $whole - 1 : min($whole - 1, (int)$m[2]);
		return $this->from <= $this->to;
	}

	/** The byte of the source's file that the first byte of sound asked for is. */
	private function first(): int {
		return $this->start + max(0, $this->from - strlen($this->tag));
	}

	private function last(): int {
		return $this->start + $this->to - strlen($this->tag);
	}

	/** Whether all of the sound is asked for, so that the file can be kept: then it is fetched from its first byte. */
	private function isWhole(): bool {
		return $this->first() === $this->start && $this->last() === $this->size - 1;
	}

	public function callback(IOutput $output): void {
		if ($this->head || $this->getStatus() === Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE) {
			return;
		}
		// A surah is longer than a request is allowed to take, and compressed it would not have the length said.
		@set_time_limit(0);
		@ini_set('zlib.output_compression', '0');
		ignore_user_abort(true); // so that what is begun is also tidied away
		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		if ($this->from < strlen($this->tag)) {
			echo substr($this->tag, $this->from, $this->to - $this->from + 1);
		}
		if ($this->to < strlen($this->tag)) {
			return;
		}
		$this->kept !== null ? $this->fromDisk($this->kept) : $this->fromSource();
	}

	/** Sends a block; false when the player is gone. */
	private function send(string $block): bool {
		echo $block;
		flush();
		return connection_status() === CONNECTION_NORMAL;
	}

	private function fromDisk(string $path): void {
		$file = fopen($path, 'rb');
		if ($file === false) {
			return;
		}
		fseek($file, $this->first());
		$left = $this->last() - $this->first() + 1;
		while ($left > 0 && ($block = fread($file, min(self::BLOCK, $left))) !== false && $block !== '') {
			$left -= strlen($block);
			if (!$this->send($block)) {
				break;
			}
		}
		fclose($file);
	}

	private function fromSource(): void {
		$whole = $this->isWhole();
		$part = $whole && $this->size === $this->surah->bytes ? $this->audio->begin($this->surah) : null;
		$keep = $part !== null ? @fopen($part, 'xb') : false;
		$first = $this->first();
		$last = $this->last();
		// The whole of it is fetched with the source's own tag, which is kept and not sent.
		$at = $keep !== false ? 0 : $first;
		$there = true;
		$take = function (string $block) use (&$at, &$keep, &$there, $part, $first, $last): bool {
			$block = substr($block, 0, $last - $at + 1);
			if ($keep !== false && @fwrite($keep, $block) !== strlen($block)) {
				fclose($keep);
				@unlink((string)$part);
				$keep = false;
			}
			$skip = max(0, $first - $at);
			$at += strlen($block);
			return $there = $skip >= strlen($block) || $this->send($skip > 0 ? substr($block, $skip) : $block);
		};
		for ($tries = 0; $there && $at <= $last && $tries < 6; $tries++) {
			$before = $at;
			try {
				$this->audio->fetch($this->surah->url, $at, $last, $take);
			} catch (\Exception) {
				// It let go in the middle, as it may of a player that takes an hour over its file: from there again.
				if ($at > $before) {
					$tries = 0;
				} elseif ($there) {
					sleep($tries);
				}
			}
		}
		if ($keep !== false) {
			fclose($keep);
			$there && $at > $last ? $this->audio->finish($this->surah, (string)$part) : @unlink((string)$part);
		}
	}
}
