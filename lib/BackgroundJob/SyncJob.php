<?php

declare(strict_types=1);

namespace OCA\Mihrab\BackgroundJob;

use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Newer corrections and Hijri months for the program on this machine, once a
 * week where the administrator has asked for them. A server has its own
 * setting for it (`--auto-sync`).
 */
class SyncJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Settings $settings,
		private Program $program,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(7 * 24 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		if (!$this->settings->sync() || $this->settings->server() !== '' || $this->program->path() === null) {
			return;
		}
		try {
			$this->program->run(['sync', '--all', '--json'], 300);
		} catch (MihrabException $e) {
			$this->logger->warning('The weekly check for newer prayer times corrections failed: ' . $e->getMessage(), ['app' => 'mihrab']);
		}
	}
}
