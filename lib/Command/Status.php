<?php

declare(strict_types=1);

namespace OCA\Mihrab\Command;

use OCA\Mihrab\Service\Connection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Status extends Command {
	public function __construct(
		private Connection $connection,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mihrab:status')->setDescription('Show where the prayer times come from, and whether it answers');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		return self::say($this->connection->status(), $output);
	}

	public static function say(array $status, OutputInterface $output): int {
		if (!$status['connected']) {
			$output->writeln("<error>Not connected:</error> {$status['error']}");
			return 1;
		}
		$output->writeln("<info>Connected</info> to the {$status['kind']} at {$status['where']} (mihrab {$status['version']})");
		return 0;
	}
}
