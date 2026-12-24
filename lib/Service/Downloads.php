<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Brings the recitations people have chosen to this server, before anybody
 * plays them. Players are only given what is here: NOTHING IS FETCHED BECAUSE
 * SOMEBODY PLAYS IT.
 *
 * The work goes on in turns of so many seconds, one at a time on the whole
 * server: while the Quran page is open it asks for them, and otherwise the
 * background job does. A turn goes on where the last one stopped, also in the
 * middle of a file.
 *
 * A recitation is here once, for everybody: one that somebody already has is
 * there at once for the next who chooses it, and it goes only when nobody has
 * it any more, and then only for room or when an administrator says so.
 */
class Downloads {
	private const APP = Application::APP_ID;
	/** Left free on the disk, whatever the administrator allows. */
	private const LEAVE_FREE = 1_000_000_000;

	private float $until = 0;

	public function __construct(
		private Library $library,
		private Shelf $shelf,
		private IAppConfig $config,
		private IClientService $http,
		private ITimeFactory $time,
		private IL10N $l,
	) {
	}

	/** Gigabytes for recordings: 0 for none, -1 for no limit. */
	public function space(): int {
		return $this->config->getValueInt(self::APP, 'recordings_gb', 20);
	}

	public function setSpace(int $gigabytes): void {
		$this->config->setValueInt(self::APP, 'recordings_gb', max(-1, min(100000, $gigabytes)));
	}

	/** What went wrong with each, and when it is tried again. */
	private function troubles(): array {
		return $this->config->getValueArray(self::APP, 'download_troubles', []);
	}

	private function trouble(string $id, ?string $message, bool $wait = true): void {
		$all = $this->troubles();
		if ($message === null ? !isset($all[$id]) : !$wait && ($all[$id]['message'] ?? '') === $message) {
			return;
		}
		$tries = ($all[$id]['tries'] ?? 0) + 1;
		unset($all[$id]);
		if ($message !== null) {
			$all[$id] = ['message' => $message, 'tries' => $tries, 'again' => $wait ? $this->time->getTime() + min(3600, 30 * 2 ** min(7, $tries)) : 0];
		}
		$this->config->setValueArray(self::APP, 'download_troubles', $all);
	}

	/** @return array<string, Recitation> what has been chosen and is not all here; what is begun comes first */
	private function pending(): array {
		$all = $this->library->all('en');
		$pending = array_filter(array_intersect_key($all, $this->library->wanted()), fn (Recitation $r): bool => !$this->shelf->has($r));
		uasort($pending, fn (Recitation $a, Recitation $b): int => count($this->shelf->files($b->id)) <=> count($this->shelf->files($a->id)));
		return $pending;
	}

	/** Bytes still to come of a recitation. */
	private function rest(Recitation $r): int {
		return array_sum(array_map($r->sizeAtSource(...), array_diff($r->numbers, array_keys($this->shelf->files($r->id))))) - $this->shelf->begun($r->id);
	}

	/** Makes room for a recitation; what nobody has chosen any more gives way. False when there is not that much to be had. */
	private function room(Recitation $r): bool {
		$rest = $this->rest($r);
		$limit = $this->space() < 0 ? INF : $this->space() * 1e9;
		$fits = fn (): bool => $this->shelf->used() + $rest <= $limit && $this->shelf->free() > $rest + self::LEAVE_FREE;
		if ($fits()) {
			return true;
		}
		$unwanted = array_diff($this->shelf->ids(), array_keys($this->library->wanted()));
		$gives = array_sum(array_map($this->shelf->used(...), $unwanted));
		if ($this->shelf->used() - $gives + $rest > $limit || $this->shelf->free() + $gives <= $rest + self::LEAVE_FREE) {
			return false; // and then nothing is deleted for it either
		}
		foreach ($unwanted as $id) {
			$this->letGo($id);
			if ($fits()) {
				return true;
			}
		}
		return $fits();
	}

	/**
	 * How it stands with every recitation that is begun, here or waiting.
	 *
	 * @return array<string, array{ready: bool, done: int, of: int, note: string}>
	 */
	public function state(): array {
		$state = [];
		$wanted = $this->library->wanted();
		$troubles = $this->troubles();
		foreach ($this->library->all('en') as $id => $r) {
			$done = count(array_intersect($r->numbers, array_keys($this->shelf->files($id))));
			$ready = $done === count($r->numbers);
			if ($done > 0 || isset($wanted[$id])) {
				$state[$id] = ['ready' => $ready, 'wanted' => isset($wanted[$id]), 'done' => $done, 'of' => count($r->numbers), 'note' => $ready ? '' : ($troubles[$id]['message'] ?? '')];
			}
		}
		return $state;
	}

	/** Deletes one recitation, unless somebody has chosen it: asked again for each, since a person may choose one while others are being deleted. */
	private function letGo(string $id): void {
		if (!isset($this->library->wanted()[$id])) {
			$this->shelf->remove($id);
		}
	}

	/** Deletes what nobody has chosen. @return int bytes */
	public function clear(): int {
		$before = $this->shelf->used();
		foreach (array_diff($this->shelf->ids(), array_keys($this->library->wanted())) as $id) {
			$this->letGo($id);
		}
		return $before - $this->shelf->used();
	}

	public function clearable(): int {
		return array_sum(array_map($this->shelf->used(...), array_diff($this->shelf->ids(), array_keys($this->library->wanted()))));
	}

	/**
	 * Downloads for so many seconds.
	 *
	 * @param ?\Closure(Recitation, int): void $done told of each surah that is finished
	 * @return bool whether there is more to do that can be done now
	 */
	public function work(int $seconds, ?\Closure $done = null): bool {
		$lock = @fopen($this->shelf->dir('', true) . '/lock', 'cb');
		if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
			return true; // another turn is on
		}
		$this->until = microtime(true) + $seconds;
		@set_time_limit($seconds + 120);
		ignore_user_abort(true);
		try {
			$troubles = $this->troubles();
			foreach ($this->pending() as $id => $r) {
				if (($troubles[$id]['again'] ?? 0) > $this->time->getTime()) {
					continue;
				}
				if (!$this->room($r)) {
					$this->trouble($id, $this->l->t('There is not enough space for it on the server. An administrator can allow more, or someone can choose fewer.'), false); // looked at every time: there may be room by now
					continue;
				}
				try {
					foreach (array_diff($r->numbers, array_keys($this->shelf->files($id))) as $number) {
						if (!isset($this->library->wanted()[$id])) {
							break; // changed their mind
						}
						if (!$this->surah($r, $number)) {
							return true; // the time is up
						}
						$this->trouble($id, null);
						$done !== null && $done($r, $number);
						if (microtime(true) >= $this->until) {
							return true;
						}
					}
				} catch (MihrabException $e) {
					$this->trouble($id, $e->getMessage());
				}
			}
			return false;
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/** Brings one surah here. False when the time was up before it was whole; what came is kept for the next turn. */
	private function surah(Recitation $r, int $number): bool {
		$dir = $this->shelf->dir($r->id, true);
		$url = $r->urlOf($number);
		$size = $this->ask($url);
		// The size is in the name: a file the source has replaced meanwhile is not gone on with.
		$part = "$dir/" . sprintf('%03d', $number) . ".$size.part";
		foreach (glob("$dir/*.part") ?: [] as $other) {
			$other !== $part && @unlink($other);
		}
		if (!$this->fetch($url, $part, $size)) {
			return false;
		}
		$new = "$dir/" . sprintf('%03d', $number) . '.new';
		$out = @fopen($new, 'wb');
		if ($out === false) {
			throw $this->unwritable();
		}
		try {
			$sound = new Sound($out);
			try {
				$r->joined ? $this->join($part, $number, $this->library->ayahs($number), $sound) : $this->copy($part, $sound);
			} catch (\UnexpectedValueException) {
				throw $this->unreadable($number);
			} catch (\RuntimeException) {
				throw $this->unwritable();
			}
			if (!fclose($out)) {
				throw $this->unwritable();
			}
			$expected = $r->expected($number);
			if ($expected !== null && abs($sound->seconds() - $expected) > max(3, $expected * .1)) {
				// Cut short, or another recording: not one to call by this surah's name.
				throw new MihrabException($this->l->t('Surah %1$s at %2$s is not the recording it was.', [(string)$number, $r->source]), MihrabException::NOT_CONNECTED);
			}
			$this->shelf->put($r->id, $number, $new, $sound->seconds(), $sound->bytes());
		} finally {
			is_resource($out) && fclose($out);
			@unlink($new);
			@unlink($part);
		}
		return true;
	}

	private function copy(string $file, Sound $sound): void {
		$in = fopen($file, 'rb');
		try {
			$sound->add($in);
		} finally {
			fclose($in);
		}
	}

	/** A ZIP with a file per ayah, `SSSAAA.mp3`, and `SSS000.mp3` for the opening: one after the other, and none left out. */
	private function join(string $file, int $number, int $ayahs, Sound $sound): void {
		$zip = new \ZipArchive();
		if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
			throw $this->unreadable($number);
		}
		try {
			$names = [];
			for ($i = 0; $i < $zip->numFiles; $i++) {
				if (preg_match('#(?:^|/)' . sprintf('%03d', $number) . '(\d{3})\.mp3$#i', $name = (string)$zip->getNameIndex($i), $m) === 1) {
					$names[(int)$m[1]] = $name;
				}
			}
			for ($ayah = isset($names[0]) ? 0 : 1; $ayah <= $ayahs; $ayah++) {
				$in = isset($names[$ayah]) ? $zip->getStream($names[$ayah]) : false;
				if ($in === false) {
					throw new MihrabException($this->l->t('Ayah %1$s of surah %2$s is not in what the source sent.', [(string)$ayah, (string)$number]), MihrabException::NOT_CONNECTED);
				}
				try {
					$sound->add($in);
				} finally {
					fclose($in);
				}
			}
		} finally {
			$zip->close();
		}
	}

	private function unwritable(): MihrabException {
		return new MihrabException($this->l->t('The disk of the server cannot be written to, or is full.'), MihrabException::NOT_CONNECTED);
	}

	private function unreadable(int $number): MihrabException {
		return new MihrabException($this->l->t('What the source sent for surah %s cannot be read.', [(string)$number]), MihrabException::NOT_CONNECTED);
	}

	private function silent(): MihrabException {
		return new MihrabException($this->l->t('The source of the recordings does not answer just now. It is tried again by itself.'), MihrabException::NOT_CONNECTED);
	}

	/** How large the source's file is now. */
	private function ask(string $url): int {
		$size = 0;
		try {
			$this->http->newClient()->get($url, [
				'headers' => ['Range' => 'bytes=0-0', 'Accept-Encoding' => 'identity'],
				'on_headers' => function ($response) use (&$size): void {
					if ($response->getStatusCode() !== 206 || preg_match('#^bytes 0-0/(\d+)$#', $response->getHeaderLine('Content-Range'), $m) !== 1) {
						throw new \RuntimeException('The source answered ' . $response->getStatusCode()); // before it sends all of it
					}
					$size = (int)$m[1];
				},
				'connect_timeout' => 10,
				'timeout' => 20,
			]);
		} catch (\Exception) {
		}
		return $size > 0 ? $size : throw $this->silent();
	}

	/** Goes on with a file until it is whole, or the time is up: then false. */
	private function fetch(string $url, string $part, int $size): bool {
		while (true) {
			clearstatcache(true, $part);
			$have = (int)@filesize($part);
			if ($have >= $size) {
				return true;
			}
			$left = $this->until - microtime(true);
			if ($left < 1) {
				return false;
			}
			$out = @fopen($part, 'ab');
			if ($out === false) {
				throw $this->unwritable();
			}
			try {
				$this->http->newClient()->get($url, [
					'headers' => ['Range' => "bytes=$have-", 'Accept-Encoding' => 'identity'],
					'sink' => $out,
					'on_headers' => function ($response) use ($have, $size): void {
						// Before the first byte is written: anything else than what was asked for would end up in the file.
						if ($response->getStatusCode() !== 206 || $response->getHeaderLine('Content-Range') !== "bytes $have-" . ($size - 1) . "/$size") {
							throw new \RuntimeException('The source answered ' . $response->getStatusCode());
						}
					},
					'connect_timeout' => 10,
					'timeout' => max(3, $left),
				]);
			} catch (\Exception) {
				// The time was up, or the source let go: what came is there to go on from.
			} finally {
				is_resource($out) && fclose($out);
			}
			clearstatcache(true, $part);
			if ((int)@filesize($part) === $have && $this->until - microtime(true) > 0) {
				throw $this->silent();
			}
		}
	}
}
