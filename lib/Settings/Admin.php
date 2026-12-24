<?php

declare(strict_types=1);

namespace OCA\Mihrab\Settings;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Shelf;
use OCA\Mihrab\Service\Updates;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private Connection $connection,
		private Program $program,
		private Downloads $downloads,
		private Shelf $shelf,
		private Settings $settings,
		private Updates $updates,
		private IL10N $l,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'main');
		Util::addScript(Application::APP_ID, 'place');
		Util::addScript(Application::APP_ID, 'admin');
		$status = $this->connection->status();
		return new TemplateResponse(Application::APP_ID, 'settings/admin', [
			'l' => $this->l,
			'status' => $status,
			'app' => $this->updates->appVersion(),
			'looked' => $this->updates->lookedAt() > 0,
			'newApp' => $this->updates->app(),
			'stored' => $this->updates->fromStore(),
			'fixed' => $this->updates->obstacle(),
			'newMihrab' => $status['connected'] ? $this->updates->newerThan('mihrab', $status['version']) : null,
			'mirrored' => $this->program->mirrored(),
			'server' => $this->settings->server(),
			'program' => $this->program->path(),
			'installed' => $this->program->installedByApp(),
			'asset' => $this->program->asset(),
			'obstacle' => $this->program->obstacle(),
			'place' => $this->settings->defaultPlace(),
			'sync' => $this->settings->sync(),
			'space' => $this->downloads->space(),
			'used' => Util::humanFileSize($this->shelf->used()),
			'unwanted' => $this->unwanted(),
		], '');
	}

	/** How much is of recitations nobody has chosen, or ''. */
	private function unwanted(): string {
		$bytes = $this->downloads->clearable();
		return $bytes > 0 ? Util::humanFileSize($bytes) : '';
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
