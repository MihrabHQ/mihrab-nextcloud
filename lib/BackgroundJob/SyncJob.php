<?php

declare(strict_types=1);

namespace OCA\Mihrab\BackgroundJob;

use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Updates;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Once a week, where the administrator has asked for it: looks for newer
 * versions, and keeps the program on this machine and its corrections and
 * Hijri months up to date. This app and a server are only told of. A server
 * has its own setting for its corrections (`--auto-sync`).
 */
class SyncJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Settings $settings,
		private Program $program,
		private Updates $updates,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(7 * 24 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		if (!$this->settings->sync()) {
			return;
		}
		$ours = $this->settings->server() === '' && $this->program->path() !== null;
		// Each for itself: one that fails does not keep the next from its turn.
		$this->attempt('look for newer versions', fn () => $this->updates->look());
		if ($ours && $this->program->installedByApp()) {
			$this->attempt('update the program', function (): void {
				if ($this->updates->newerThan('mihrab', $this->program->version()) !== null) {
					@set_time_limit(900);
					$this->program->install();
				}
			});
		}
		if ($ours) {
			$this->attempt('fetch newer corrections', fn () => $this->program->run(['sync', '--all', '--json'], 300));
		}
	}

	private function attempt(string $what, callable $do): void {
		try {
			$do();
		} catch (MihrabException $e) {
			$this->logger->warning("The weekly check could not $what: " . $e->getMessage(), ['app' => 'mihrab']);
		}
	}
}
