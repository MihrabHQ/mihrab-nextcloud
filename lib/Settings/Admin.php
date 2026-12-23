<?php

declare(strict_types=1);

namespace OCA\Mihrab\Settings;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Service\Audio;
use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private Connection $connection,
		private Program $program,
		private Audio $audio,
		private Settings $settings,
		private IL10N $l,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'main');
		Util::addScript(Application::APP_ID, 'place');
		Util::addScript(Application::APP_ID, 'admin');
		return new TemplateResponse(Application::APP_ID, 'settings/admin', [
			'l' => $this->l,
			'status' => $this->connection->status(),
			'server' => $this->settings->server(),
			'program' => $this->program->path(),
			'installed' => $this->program->installedByApp(),
			'asset' => $this->program->asset(),
			'obstacle' => $this->program->obstacle(),
			'place' => $this->settings->defaultPlace(),
			'sync' => $this->settings->sync(),
			'space' => $this->audio->space(),
			'used' => Util::humanFileSize($this->audio->used()),
		], '');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
