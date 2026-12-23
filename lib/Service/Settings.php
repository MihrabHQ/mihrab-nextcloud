<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * What is kept: the server's address, a place for everyone, and each reader's
 * own place and choices.
 *
 * @psalm-type Place = array{placeId?: string, lat?: float, lon?: float, name: string, country?: string}
 */
class Settings {
	private const APP = Application::APP_ID;

	public function __construct(
		private IAppConfig $app,
		private IUserConfig $user,
		private IL10N $l,
	) {
	}

	/** The address of `mihrab serve`, or '' to use the program on this machine. */
	public function server(): string {
		return $this->app->getValueString(self::APP, 'server');
	}

	public function setServer(string $url): void {
		$this->app->setValueString(self::APP, 'server', $url);
	}

	public function sync(): bool {
		return $this->app->getValueBool(self::APP, 'sync');
	}

	public function setSync(bool $on): void {
		$this->app->setValueBool(self::APP, 'sync', $on);
	}

	/** @return ?Place */
	public function defaultPlace(): ?array {
		return $this->app->getValueArray(self::APP, 'place') ?: null;
	}

	public function setDefaultPlace(?array $place): void {
		$this->app->setValueArray(self::APP, 'place', $place === null ? [] : $this->place($place));
	}

	/** @return ?Place the reader's own place */
	public function userPlace(string $userId): ?array {
		return $this->user->getValueArray($userId, self::APP, 'place') ?: null;
	}

	/** @return array{asr: string, clock: string} */
	public function userChoices(string $userId): array {
		return [
			'asr' => $this->user->getValueString($userId, self::APP, 'asr', 'printed'),
			'clock' => $this->user->getValueString($userId, self::APP, 'clock', '24h'),
		];
	}

	public function saveUser(string $userId, ?array $place, string $asr, string $clock): void {
		if (!in_array($asr, ['printed', 'shafii', 'hanafi'], true) || !in_array($clock, ['24h', '12h'], true)) {
			throw new MihrabException($this->l->t('That is not one of the choices.'), MihrabException::REFUSED);
		}
		$this->user->setValueArray($userId, self::APP, 'place', $place === null ? [] : $this->place($place));
		$this->user->setValueString($userId, self::APP, 'asr', $asr);
		$this->user->setValueString($userId, self::APP, 'clock', $clock);
	}

	/**
	 * A place as it is kept, with nothing else that was sent along.
	 *
	 * @return Place
	 */
	private function place(array $in): array {
		$name = is_string($in['name'] ?? null) ? mb_substr(trim($in['name']), 0, 200) : '';
		if (is_string($in['placeId'] ?? null) && preg_match('/^[a-z]+:[\w.-]{1,60}$/', $in['placeId']) === 1) {
			$place = ['placeId' => $in['placeId'], 'name' => $name !== '' ? $name : $in['placeId']];
			if (is_string($in['country'] ?? null) && preg_match('/^[A-Z]{2}$/', $in['country']) === 1) {
				$place['country'] = $in['country'];
			}
			return $place;
		}
		if (is_numeric($in['lat'] ?? null) && is_numeric($in['lon'] ?? null) && abs((float)$in['lat']) <= 90 && abs((float)$in['lon']) <= 180) {
			$lat = round((float)$in['lat'], 5);
			$lon = round((float)$in['lon'], 5);
			return ['lat' => $lat, 'lon' => $lon, 'name' => $name !== '' ? $name : "$lat, $lon"];
		}
		throw new MihrabException($this->l->t('That is not a place.'), MihrabException::REFUSED);
	}
}
