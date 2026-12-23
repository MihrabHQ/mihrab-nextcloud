<?php

declare(strict_types=1);

namespace OCA\Mihrab\Controller;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/** The reader's own place and choices. */
class PlaceController extends Controller {
	public function __construct(
		IRequest $request,
		private Times $times,
		private Settings $settings,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function search(string $q = ''): DataResponse {
		try {
			return new DataResponse(['places' => $this->times->search($q)]);
		} catch (MihrabException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}

	#[NoAdminRequired]
	public function save(?array $place = null, string $asr = 'printed', string $clock = '24h'): DataResponse {
		try {
			$this->settings->saveUser((string)$this->userId, $place, $asr, $clock);
			return new DataResponse([]);
		} catch (MihrabException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
