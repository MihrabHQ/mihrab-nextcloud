<?php

declare(strict_types=1);

namespace OCA\Mihrab\Controller;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IDateTimeFormatter;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private Times $times,
		private Settings $settings,
		private IDateTimeFormatter $dates,
		private IGroupManager $groups,
		private IURLGenerator $url,
		private IL10N $l,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $month = ''): TemplateResponse {
		$user = (string)$this->userId;
		$params = [
			'l' => $this->l,
			'day' => null,
			'month' => null,
			'error' => null,
			'mendUrl' => null,
			'choices' => $this->settings->userChoices($user),
			'place' => $this->settings->userPlace($user),
			'times' => $this->times,
			'date' => fn (string $iso, string $format = 'long'): string => $this->date($iso, $format),
		];
		try {
			$params['day'] = $this->times->today($user);
			$shown = $month !== '' ? $month : substr($params['day']['date'], 0, 7);
			$params['month'] = $this->times->month($user, $shown);
			$params['shown'] = $shown;
		} catch (MihrabException $e) {
			$params['error'] = $e->getMessage();
			if ($e->getCode() === MihrabException::NOT_CONNECTED && $this->groups->isAdmin($user)) {
				$params['mendUrl'] = $this->url->linkToRoute('settings.AdminSettings.index', ['section' => Application::APP_ID]);
			}
		}
		Util::addStyle(Application::APP_ID, 'main');
		Util::addScript(Application::APP_ID, 'place');
		Util::addScript(Application::APP_ID, 'main');
		return new TemplateResponse(Application::APP_ID, 'main', $params);
	}

	/** A calendar date, which has no time zone, in the reader's language. */
	private function date(string $iso, string $format): string {
		$utc = new \DateTimeZone('UTC');
		$at = new \DateTime($iso . ' 12:00', $utc);
		if ($format === 'month') {
			$f = !class_exists(\IntlDateFormatter::class) ? null : \IntlDateFormatter::create($this->l->getLocaleCode(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $utc, null, 'LLLL y');
			return ($f ? $f->format($at) : false) ?: substr($iso, 0, 7);
		}
		return (string)$this->dates->formatDate($at, $format, $utc);
	}
}
