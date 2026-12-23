<?php

declare(strict_types=1);

namespace OCA\Mihrab\Dashboard;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;

/** Today on the dashboard: in the browser, and in the Nextcloud apps that show widgets. */
class TodayWidget implements IReloadableWidget, IIconWidget, IButtonWidget {
	public function __construct(
		private Times $times,
		private Settings $settings,
		private ITimeFactory $time,
		private IURLGenerator $url,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return Application::APP_ID;
	}

	public function getTitle(): string {
		return $this->l->t('Prayer times');
	}

	public function getOrder(): int {
		return 20;
	}

	public function getIconClass(): string {
		return 'icon-mihrab';
	}

	public function getIconUrl(): string {
		return $this->image('app-dark.svg');
	}

	public function getUrl(): ?string {
		return $this->url->linkToRouteAbsolute('mihrab.page.index');
	}

	public function load(): void {
		\OCP\Util::addStyle(Application::APP_ID, 'icon');
	}

	public function getReloadInterval(): int {
		return 60;
	}

	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(WidgetButton::TYPE_MORE, (string)$this->getUrl(), $this->l->t('This month'))];
	}

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		try {
			$day = $this->times->today($userId);
		} catch (MihrabException $e) {
			return new WidgetItems([], $e->getMessage());
		}
		if ($day['times'] === null) {
			return new WidgetItems([], (string)($day['note'] ?? $this->l->t('There are no times for today.')));
		}
		$clock = $this->settings->userChoices($userId)['clock'];
		$next = $day['next'] ?? null;
		$items = [];
		foreach (Times::PRAYERS as $prayer) {
			$isNext = $next !== null && $next['prayer'] === $prayer && $next['date'] === $day['date'];
			$items[] = $this->item($day, $prayer, $day['times'][$prayer]['printed'], $clock, $isNext ? $next['iso'] : null);
		}
		// The next prayer can be another day's: tomorrow's Fajr, or in a northern summer last night's ʿIshāʾ.
		if ($next !== null && $next['date'] !== $day['date']) {
			$row = $this->item($day, $next['prayer'], $next['printed'], $clock, $next['iso'], $next['date']);
			if ($next['date'] > $day['date']) {
				// Tomorrow's, in the row of today's, which has passed: at the end it was the one row that did not fit.
				$items[array_search($next['prayer'], Times::PRAYERS, true)] = $row;
			} else {
				array_unshift($items, $row);
			}
		}
		// The dashboard shows six beside its link to the page.
		return new WidgetItems(array_slice($items, 0, min($limit, 6)));
	}

	private function item(array $day, string $prayer, string $printed, string $clock, ?string $nextIso, ?string $date = null): WidgetItem {
		$title = $this->times->label($prayer) . ' · ' . Times::shown($printed, $clock);
		return new WidgetItem(
			$title,
			$nextIso !== null ? $this->until($nextIso) : (string)$day['place']['name'],
			(string)$this->getUrl(),
			$this->image($nextIso !== null ? 'next.svg' : "$prayer.svg"),
			($date ?? $day['date']) . ' ' . $prayer,
		);
	}

	private function until(string $iso): string {
		$minutes = max(0, (int)ceil((strtotime($iso) - $this->time->getTime()) / 60));
		return $minutes < 60
			? $this->l->t('Next, in %d min', [$minutes])
			: $this->l->t('Next, in %1$d h %2$d min', [intdiv($minutes, 60), $minutes % 60]);
	}

	private function image(string $file): string {
		return $this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, $file));
	}
}
