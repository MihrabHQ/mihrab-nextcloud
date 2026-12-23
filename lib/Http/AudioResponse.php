<?php

declare(strict_types=1);

namespace OCA\Mihrab\Http;

use OCA\Mihrab\Service\Surah;
use OCA\Mihrab\Service\Tag;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;

/**
 * A surah as a file: this app's tag, and after it the sound that is on this
 * server's disk. To the player it is one file with one length, that can be
 * asked for from any byte of it.
 *
 * @template-extends Response<int, array<string, mixed>>
 */
class AudioResponse extends Response implements ICallbackResponse {
	private const BLOCK = 262144;

	private string $tag;
	private int $from = 0;
	private int $to;

	public function __construct(
		private string $file,
		Surah $surah,
		string $range,
		private bool $head,
		bool $download = false,
	) {
		parent::__construct();
		$this->tag = Tag::for($surah);
		$whole = strlen($this->tag) + $surah->bytes;
		$this->to = $whole - 1;

		$this->addHeader('Accept-Ranges', 'bytes');
		$this->addHeader('X-Accel-Buffering', 'no');
		$this->addHeader('Cache-Control', 'private, max-age=86400');
		if (!$this->read($range, $whole)) {
			$this->setStatus(Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
			$this->addHeader('Content-Range', "bytes */$whole");
			return;
		}
		$this->addHeader('Content-Type', 'audio/mpeg');
		$this->addHeader('Content-Length', (string)($this->to - $this->from + 1));
		if ($this->from > 0 || $this->to < $whole - 1 || preg_match('/^bytes=\d/', $range) === 1) {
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

	public function callback(IOutput $output): void {
		if ($this->head || $this->getStatus() === Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE) {
			return;
		}
		// A player may take its time over a surah, and compressed it would not have the length said.
		@set_time_limit(0);
		@ini_set('zlib.output_compression', '0');
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		$tag = strlen($this->tag);
		if ($this->from < $tag) {
			echo substr($this->tag, $this->from, $this->to - $this->from + 1);
		}
		$left = $this->to - max($tag, $this->from) + 1;
		$file = $left > 0 ? fopen($this->file, 'rb') : false;
		if ($file === false) {
			return;
		}
		fseek($file, max(0, $this->from - $tag));
		while ($left > 0 && ($block = fread($file, min(self::BLOCK, $left))) !== false && $block !== '') {
			$left -= strlen($block);
			echo $block;
			flush();
		}
		fclose($file);
	}
}
