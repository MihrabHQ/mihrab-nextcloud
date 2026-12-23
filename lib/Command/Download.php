<?php

declare(strict_types=1);

namespace OCA\Mihrab\Command;

use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Recitation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Download extends Command {
	public function __construct(
		private Downloads $downloads,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mihrab:download')->setDescription('Download the recitations people have chosen, now and not in the background');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			do {
				$start = microtime(true);
				$more = $this->downloads->work(3600, fn (Recitation $r, int $number) => $output->writeln("$r->reciter, $r->reading: $number"));
				if ($more && microtime(true) - $start < 1) {
					sleep(5); // another one is at it
				}
			} while ($more);
			$left = 0;
			foreach ($this->downloads->state() as $id => $s) {
				if ($s['wanted']) {
					$output->writeln($s['ready'] ? "<info>$id</info>: on this server" : "<error>$id</error>: {$s['done']} of {$s['of']}. {$s['note']}");
					$left += $s['ready'] ? 0 : 1;
				}
			}
			return $left > 0 ? 1 : 0;
		} catch (MihrabException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
	}
}
