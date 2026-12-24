<?php

declare(strict_types=1);

namespace OCA\Mihrab\Controller;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Shelf;
use OCA\Mihrab\Service\Updates;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Util;

/** For administrators only: a controller's methods are, unless they say otherwise. */
class AdminController extends Controller {
	public function __construct(
		IRequest $request,
		private Connection $connection,
		private Settings $settings,
		private Program $program,
		private Downloads $downloads,
		private Shelf $shelf,
		private Updates $updates,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function answer(callable $do): DataResponse {
		try {
			return new DataResponse($do());
		} catch (MihrabException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	public function connect(string $url = ''): DataResponse {
		return $this->answer(fn () => $this->connection->connect($url));
	}

	public function find(): DataResponse {
		return $this->answer(fn () => ['url' => $this->connection->find()
			?? throw new MihrabException($this->l->t('No Mihrab server answers at the usual addresses. Enter its address instead.'))]);
	}

	#[PasswordConfirmationRequired]
	public function install(): DataResponse {
		return $this->answer(function () {
			$this->program->install();
			return $this->connection->connect('');
		});
	}

	/** Asks GitHub for the newest versions. */
	public function look(): DataResponse {
		return $this->answer(function () {
			$this->updates->look();
			return [];
		});
	}

	/** Updates this app. The program is updated by `install`. */
	#[PasswordConfirmationRequired]
	public function update(): DataResponse {
		return $this->answer(fn () => ['version' => $this->updates->updateApp()]);
	}

	public function place(?array $place = null): DataResponse {
		return $this->answer(function () use ($place) {
			$this->settings->setDefaultPlace($place);
			return [];
		});
	}

	public function space(int $gigabytes = 20): DataResponse {
		return $this->answer(function () use ($gigabytes) {
			$this->downloads->setSpace($gigabytes);
			return [];
		});
	}

	/** Deletes the recitations nobody has chosen. */
	public function clear(): DataResponse {
		return $this->answer(fn () => ['freed' => $this->downloads->clear(), 'used' => Util::humanFileSize($this->shelf->used())]);
	}

	public function sync(bool $on = false): DataResponse {
		return $this->answer(function () use ($on) {
			$this->settings->setSync($on);
			return [];
		});
	}
}
