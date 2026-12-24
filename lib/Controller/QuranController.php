<?php

declare(strict_types=1);

namespace OCA\Mihrab\Controller;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Http\AudioResponse;
use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\Keys;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Recitation;
use OCA\Mihrab\Service\Shelf;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IDateTimeFormatter;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Util;

/** The Quran page: which recitations a person has, and the keys of their music players. */
class QuranController extends Controller {
	public function __construct(
		IRequest $request,
		private Library $library,
		private Keys $keys,
		private Shelf $shelf,
		private Downloads $downloads,
		private IFactory $languages,
		private IGroupManager $groups,
		private IDateTimeFormatter $dates,
		private IURLGenerator $url,
		private IL10N $l,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$user = (string)$this->userId;
		$params = [
			'l' => $this->l,
			'recitations' => [],
			'state' => [],
			'off' => false,
			'size' => fn (int $bytes): string => Util::humanFileSize($bytes),
			'chosen' => $this->library->chosen($user),
			'playlists' => $this->library->playlists($user),
			'error' => null,
			'mendUrl' => null,
			'user' => $user,
			// What a player calls the server's address: it adds "/rest/…" itself.
			'address' => rtrim($this->url->linkToRouteAbsolute('mihrab.page.index'), '/'),
			'keys' => $this->keys->list($user),
			'when' => fn (int $time): string => $this->dates->formatTimeSpan($time),
			'date' => fn (int $time): string => $this->dates->formatDate($time, 'medium'),
		];
		try {
			// Theirs first, and then in the order of the Mihrab app.
			$all = $this->library->all($this->languages->findLanguage(Application::APP_ID));
			$params['recitations'] = array_map(
				fn (Recitation $r): Recitation => $r->with($this->shelf->files($r->id)),
				array_intersect_key($all, array_flip($params['chosen'])) + $all,
			);
			$params['state'] = $this->downloads->state();
			$params['off'] = $this->downloads->space() === 0;
		} catch (MihrabException $e) {
			$params['error'] = $e->getMessage();
			if ($this->groups->isAdmin($user)) {
				$params['mendUrl'] = $this->url->linkToRoute('settings.AdminSettings.index', ['section' => Application::APP_ID]);
			}
		}
		Util::addStyle(Application::APP_ID, 'main');
		Util::addScript(Application::APP_ID, 'place');
		Util::addScript(Application::APP_ID, 'quran');
		return new TemplateResponse(Application::APP_ID, 'quran', $params);
	}

	private function answer(callable $do): DataResponse {
		try {
			return new DataResponse($do());
		} catch (MihrabException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function choose(array $recitations = []): DataResponse {
		return $this->answer(function () use ($recitations) {
			$this->library->choose((string)$this->userId, $recitations);
			return ['state' => $this->downloads->state()];
		});
	}

	#[NoAdminRequired]
	public function players(bool $playlists): DataResponse {
		return $this->answer(function () use ($playlists) {
			$this->library->setPlaylists((string)$this->userId, $playlists);
			return [];
		});
	}

	/**
	 * How it stands with the downloads. While the page is open it asks again
	 * and again, and each time a turn of downloading is done before the answer.
	 */
	#[NoAdminRequired]
	public function download(): DataResponse {
		return $this->answer(function () {
			$more = $this->downloads->work(8);
			return ['state' => $this->downloads->state(), 'more' => $more];
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 3600)]
	public function createKey(string $name = ''): DataResponse {
		return $this->answer(fn () => ['key' => $this->keys->create((string)$this->userId, $name), 'keys' => $this->keys->list((string)$this->userId)]);
	}

	#[NoAdminRequired]
	public function deleteKey(int $id): DataResponse {
		return $this->answer(function () use ($id) {
			$this->keys->delete((string)$this->userId, $id);
			return [];
		});
	}

	/** Al-Fatihah of a recitation that is on this server. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function listen(string $recitation): Response {
		try {
			$r = $this->library->all('en')[$recitation] ?? null;
			$surah = $r?->with($this->shelf->files($recitation))->surah(1);
			$file = $surah === null ? null : $this->shelf->file($surah);
			return $file === null
				? new DataResponse([], Http::STATUS_NOT_FOUND)
				: new AudioResponse($file, $surah, $this->request->getHeader('Range'), $this->request->getMethod() === 'HEAD');
		} catch (MihrabException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}
}
