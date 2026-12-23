<?php

declare(strict_types=1);

namespace OCA\Mihrab\BackgroundJob;

use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\MihrabException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Goes on with downloading the recitations that have been chosen, also when
 * nobody has the page open. From the system's cron it takes ten minutes at a
 * time; where Nextcloud does its jobs as pages are visited, less than a page
 * may take.
 */
class DownloadJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Downloads $downloads,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(60);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		try {
			$this->downloads->work(PHP_SAPI === 'cli' ? 600 : 20);
		} catch (MihrabException $e) {
			// The list of recitations is not to be had: Mihrab is not connected, which the settings say.
			$this->logger->info('No recitations are downloaded: ' . $e->getMessage(), ['app' => 'mihrab']);
		}
	}
}
