<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;

/**
 * The prayer times, from mihrab-cli, whichever way it is reached.
 *
 * NOT ONE MINUTE IS WORKED OUT HERE: what the CLI prints is what is shown.
 * An answer is kept until the next prayer or the place's midnight, whichever
 * comes first, so that "next" is never one that has passed.
 */
class Times {
	public const PRAYERS = ['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'];

	private ICache $cache;

	public function __construct(
		private Settings $settings,
		private Program $program,
		private IClientService $http,
		private ITimeFactory $time,
		private IL10N $l,
		ICacheFactory $caches,
	) {
		$this->cache = $caches->createDistributed('mihrab-');
	}

	public function source(): Source {
		$server = $this->settings->server();
		return $server !== '' ? $this->serverAt($server) : new ProgramSource($this->program);
	}

	public function serverAt(string $url, int $timeout = 15): ServerSource {
		return new ServerSource($this->http, $this->l, $url, $timeout);
	}

	/** @return array{date: string, times: ?array<string, array{printed: string, iso: string}>, next: ?array, place: array, source: array, clock: array} */
	public function today(string $userId): array {
		$where = $this->where($userId);
		return $this->remember('today', $where, function () use ($where): array {
			$day = $this->source()->today($where);
			$this->check($day, isset($day['date'], $day['place']['name'], $day['source']['status']) && array_key_exists('times', $day));
			return $day;
		}, fn (array $day): int => $this->lifetime($day));
	}

	/** @return array{from: string, to: string, days: list<array{date: string, status: string, times: ?array<string, string>}>} */
	public function month(string $userId, string $month): array {
		if (preg_match('/^(?:19|20|21)\d\d-(?:0[1-9]|1[0-2])$/', $month) !== 1) {
			throw new MihrabException($this->l->t('That is not a month.'), MihrabException::REFUSED);
		}
		$where = $this->where($userId);
		return $this->remember("month $month", $where, function () use ($month, $where): array {
			$answer = $this->source()->month($month, $where);
			$this->check($answer, is_array($answer['days'] ?? null) && $answer['days'] !== []);
			return $answer;
		}, fn (): int => 6 * 3600);
	}

	/** @return list<array{placeId: string, name: string, country: string, authority: string}> */
	public function search(string $query): array {
		$query = mb_substr(trim($query), 0, 100);
		if (mb_strlen($query) < 2) {
			return [];
		}
		$answer = $this->source()->places($query, 40);
		$this->check($answer, is_array($answer['places'] ?? null));
		return array_values(array_map(fn (array $p): array => [
			'placeId' => (string)$p['id'],
			'name' => (string)$p['name'],
			'country' => (string)$p['country'],
			'authority' => (string)$p['authority'],
		], $answer['places']));
	}

	/** What to ask for: the reader's place, else the one for everyone, else the server's own. */
	private function where(string $userId): array {
		$place = $this->settings->userPlace($userId) ?? $this->settings->defaultPlace();
		if ($place === null && !$this->remember('own place', [], fn (): array => ['own' => $this->source()->hasOwnPlace()], fn (): int => 600)['own']) {
			if ($this->settings->server() === '' && $this->program->path() === null) {
				throw new MihrabException($this->l->t('Prayer times are not connected yet. An administrator does that under Administration settings, Mihrab.'), MihrabException::NOT_CONNECTED);
			}
			throw new MihrabException($this->l->t('Choose your city to see its prayer times.'), MihrabException::NO_PLACE);
		}
		$where = array_intersect_key($place ?? [], ['placeId' => 1, 'lat' => 1, 'lon' => 1]);
		$asr = $this->settings->userChoices($userId)['asr'];
		return $asr === 'printed' ? $where : $where + ['asr' => $asr];
	}

	private function remember(string $what, array $where, callable $ask, callable $lifetime): array {
		$key = hash('sha256', json_encode([$what, $where, $this->settings->server(), $this->program->path()], JSON_THROW_ON_ERROR));
		$kept = $this->cache->get($key);
		if (is_array($kept)) {
			return $kept;
		}
		$answer = $ask();
		$seconds = $lifetime($answer);
		if ($seconds > 0) {
			$this->cache->set($key, $answer, $seconds);
		}
		return $answer;
	}

	private function lifetime(array $day): int {
		$now = $this->time->getTime();
		$midnight = 86400 - (($now + 60 * (int)($day['clock']['offsetMinutes'] ?? 0)) % 86400);
		$next = strtotime((string)($day['next']['iso'] ?? ''));
		return min(3600, $midnight, $next === false ? 600 : $next - $now);
	}

	private function check(array $answer, bool $whole): void {
		if (!$whole) {
			throw new MihrabException($this->l->t('Mihrab gave an answer this app does not understand. One of the two is probably too old.'), MihrabException::NOT_CONNECTED);
		}
	}

	/**
	 * What the top of the page counts down to: the next prayer, and the times
	 * that are not prayers (sunrise, the night's middle and last third) that
	 * come before it. The page moves on through them by itself.
	 *
	 * @return ?array{from: ?array, prayer: array, marks: list<array>, phase: string}
	 */
	public function countdown(array $day, string $clock): ?array {
		$upcoming = $day['upcoming'] ?? [];
		$marks = [];
		$prayer = null;
		foreach ($upcoming as $mark) {
			if ($mark['kind'] === 'prayer') {
				$prayer = $mark;
				break;
			}
			$marks[] = $mark;
		}
		if ($prayer === null) {
			return null;
		}
		$shown = fn (array $m): array => ['label' => $this->label($m['key']), 'time' => self::shown($m['printed'], $clock), 'iso' => $m['iso'], 'key' => $m['key']];
		$from = $day['previous'] ?? null;
		return [
			'from' => $from === null ? null : $shown($from),
			'prayer' => $shown($prayer),
			'marks' => array_map($shown, $marks),
			'phase' => match ($from['key'] ?? 'isha') {
				'fajr' => $marks !== [] ? 'dawn' : 'day',
				'dhuhr' => 'day',
				'asr' => 'afternoon',
				'maghrib' => 'dusk',
				default => 'night',
			},
		];
	}

	/** '14:56' as the reader reads it. */
	public static function shown(string $hhmm, string $clock): string {
		if ($clock !== '12h' || preg_match('/^(\d\d):(\d\d)$/', $hhmm, $m) !== 1) {
			return $hhmm;
		}
		$h = (int)$m[1];
		// Isolated (U+2068, U+2069), or a line of Arabic puts the AM before the hour.
		return sprintf("\u{2068}%d:%s %s\u{2069}", $h % 12 ?: 12, $m[2], $h < 12 ? 'AM' : 'PM');
	}

	public function label(string $prayer): string {
		return match ($prayer) {
			'fajr' => $this->l->t('Fajr'),
			'sunrise' => $this->l->t('Sunrise'),
			'dhuhr' => $this->l->t('Dhuhr'),
			'asr' => $this->l->t('Asr'),
			'maghrib' => $this->l->t('Maghrib'),
			'isha' => $this->l->t('Isha'),
			'midnight' => $this->l->t('Islamic midnight'),
			'lastThird' => $this->l->t('Last third of the night'),
			default => $prayer,
		};
	}

	/** '14 Rajab 1448 AH' in the reader's language. */
	public function hijri(string $date): string {
		if (preg_match('/^(\d+) (.+) (\d+) AH$/u', $date, $m) !== 1) {
			return $date;
		}
		$month = match ($m[2]) {
			'Muharram' => $this->l->t('Muharram'),
			'Safar' => $this->l->t('Safar'),
			'Rabiʻ I' => $this->l->t('Rabiʻ I'),
			'Rabiʻ II' => $this->l->t('Rabiʻ II'),
			'Jumada I' => $this->l->t('Jumada I'),
			'Jumada II' => $this->l->t('Jumada II'),
			'Rajab' => $this->l->t('Rajab'),
			'Shaʻban' => $this->l->t('Shaʻban'),
			'Ramadan' => $this->l->t('Ramadan'),
			'Shawwal' => $this->l->t('Shawwal'),
			'Dhuʻl-Qiʻdah' => $this->l->t('Dhuʻl-Qiʻdah'),
			'Dhuʻl-Hijjah' => $this->l->t('Dhuʻl-Hijjah'),
			default => $m[2],
		};
		return $this->l->t('%1$s %2$s %3$s AH', [$m[1], $month, $m[3]]);
	}

	/** What the times are, in a line: whether they were held to the published timetable, or only worked out. */
	public function basis(array $source): string {
		return match ($source['status'] ?? '') {
			'certified' => $this->l->t('Matches the published timetable.'),
			'method-only' => $this->l->t('Past the last date checked against the published timetable: a minute may differ now and then.'),
			'fallback' => $this->l->t('No timetable is published for this place that Mihrab knows of. These times are a calculation; ask your local mosque which times it follows.'),
			default => '',
		};
	}
}
