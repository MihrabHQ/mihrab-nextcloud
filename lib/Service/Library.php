<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;

/**
 * The recitations, and which of them each person has chosen.
 *
 * The catalogue is mihrab-cli's (`quran catalog`), kept for a day, and longer
 * when the CLI does not answer: a player in the middle of a surah should not
 * hear of it.
 */
class Library {
	private const APP = Application::APP_ID;
	private const KEEP = 24 * 3600;
	/** Languages whose readers know the surahs by their Arabic names. */
	private const ARABIC_SCRIPT = ['ar', 'ur', 'fa', 'ps', 'sd', 'ckb', 'ug'];

	private ?array $catalogue = null;

	public function __construct(
		private Times $times,
		private Disk $disk,
		private IUserConfig $config,
		private IFactory $languages,
		private ITimeFactory $time,
		private IL10N $l,
		private Shelf $shelf,
	) {
	}

	private function fits(mixed $catalogue): bool {
		return count($catalogue['surahs'] ?? []) === 114 && isset($catalogue['recitations'][0]['files'], $catalogue['recitations'][0]['missing']);
	}

	private function catalogue(): array {
		if ($this->catalogue !== null) {
			return $this->catalogue;
		}
		$file = $this->disk->dir('mihrab-quran', true) . '/catalogue.json';
		$kept = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
		$kept = $this->fits($kept) ? $kept : null; // of an earlier version of the app
		if (is_array($kept) && filemtime($file) > $this->time->getTime() - self::KEEP) {
			return $this->catalogue = $kept;
		}
		try {
			$answer = $this->times->source()->quran();
			if (!$this->fits($answer)) {
				throw new MihrabException($this->l->t('Mihrab gave an answer this app does not understand. One of the two is probably too old.'), MihrabException::NOT_CONNECTED);
			}
			$new = $file . '.' . bin2hex(random_bytes(4));
			if (@file_put_contents($new, json_encode($answer)) !== false) {
				@rename($new, $file);
			}
			return $this->catalogue = $answer;
		} catch (MihrabException $e) {
			if (is_array($kept)) {
				return $this->catalogue = $kept;
			}
			throw $e;
		}
	}

	private function arabic(string $language): bool {
		return in_array(strtolower(substr($language, 0, 2)), self::ARABIC_SCRIPT, true) || str_starts_with($language, 'ckb');
	}

	/** What all of it is, in a player. */
	private function quran(bool $arabic): string {
		return $arabic ? 'القرآن الكريم' : 'Quran';
	}

	/** @return array<string, Recitation> every recitation there is, by id, named in this language */
	public function all(string $language): array {
		$arabic = $this->arabic($language);
		$catalogue = $this->catalogue();
		$surahs = array_column($catalogue['surahs'], $arabic ? 'arabicName' : 'name');
		$also = array_column($catalogue['surahs'], $arabic ? 'name' : 'arabicName');
		$all = [];
		foreach ($catalogue['recitations'] as $r) {
			// The address is from the catalogue; anything but the web is not one to fetch from.
			if (preg_match('/^[a-z0-9-]+$/', (string)$r['id']) !== 1 || preg_match('#^https?://#', (string)$r['url']) !== 1) {
				continue;
			}
			$name = $arabic ? 'arabicName' : 'name';
			$other = $arabic ? 'name' : 'arabicName';
			$reading = fn (bool $arabic): string => $r['riwayah'][$arabic ? 'arabicName' : 'fullName']
				. (is_array($r['style'] ?? null) ? ($arabic ? '، ' : ', ') . $r['style'][$arabic ? 'arabicName' : 'name'] : '');
			$all[$r['id']] = new Recitation(
				$r['id'],
				$r['reciter']['id'],
				$r['reciter'][$name],
				$reading($arabic),
				$this->quran($arabic) . ' (' . $reading($arabic) . ')',
				$r['source']['name'],
				$r['url'],
				$r['files'] === 'ayah',
				array_values(array_diff(range(1, 114), $r['missing'])),
				$surahs,
				$r['bytes'],
				$r['seconds'],
				$r['notices'],
				$r['reciter'][$other] . ' ' . $reading(!$arabic),
				$also,
			);
		}
		return $all;
	}

	/** @return array<string, Recitation> what this person's players have: what they have chosen and is on this server, all of it */
	public function of(IUser $user): array {
		$language = $this->languages->getUserLanguage($user);
		$mine = array_intersect_key($this->all($language), array_flip($this->chosen($user->getUID())));
		$mine = array_map(fn (Recitation $r): Recitation => $r->with($this->shelf->files($r->id)), array_filter($mine, $this->shelf->has(...)));
		if (!$this->playlists($user->getUID())) {
			return $mine;
		}
		$times = array_count_values(array_map(fn (Recitation $r): string => $r->reciterId, $mine));
		// The reciter's name, and the reading too where there are two of his.
		return array_map(fn (Recitation $r): Recitation => $r->asPlaylist(
			$r->reciter . ($times[$r->reciterId] > 1 ? " ($r->reading)" : ''), $this->quran($this->arabic($language))), $mine);
	}

	/** Whether this person's players have each recitation as a playlist, and no reciter among the artists. */
	public function playlists(string $userId): bool {
		return $this->config->getValueBool($userId, self::APP, 'playlists', true);
	}

	public function setPlaylists(string $userId, bool $on): void {
		$this->config->setValueBool($userId, self::APP, 'playlists', $on);
	}

	/** @return array<string, true> every recitation somebody here has chosen */
	public function wanted(): array {
		$wanted = [];
		foreach ($this->config->getValuesByUsers(self::APP, 'recitations', ValueType::ARRAY) as $ids) {
			foreach (is_array($ids) ? array_filter($ids, 'is_string') : [] as $id) {
				$wanted[$id] = true;
			}
		}
		return $wanted;
	}

	/** How many ayahs a surah has, as the files of ayahs are counted. */
	public function ayahs(int $surah): int {
		return (int)$this->catalogue()['surahs'][$surah - 1]['ayahs'];
	}

	/** @return list<string> */
	public function chosen(string $userId): array {
		return array_values(array_filter($this->config->getValueArray($userId, self::APP, 'recitations'), 'is_string'));
	}

	/** @param array $ids */
	public function choose(string $userId, array $ids): void {
		$this->config->setValueArray($userId, self::APP, 'recitations', array_values(array_intersect(array_keys($this->all('en')), $ids)));
	}

	/** @param array<string, Recitation> $recitations */
	public static function surah(array $recitations, string $id): ?Surah {
		if (preg_match('/^(.+)-(\d{3})$/', $id, $m) !== 1 || !isset($recitations[$m[1]]) || !in_array((int)$m[2], $recitations[$m[1]]->numbers, true)) {
			return null;
		}
		return $recitations[$m[1]]->surah((int)$m[2]);
	}
}
