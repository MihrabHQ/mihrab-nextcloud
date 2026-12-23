<?php

declare(strict_types=1);

namespace OCA\Mihrab\Command;

use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Install extends Command {
	public function __construct(
		private Program $program,
		private Connection $connection,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mihrab:install')->setDescription('Download the released mihrab program for this machine, or update it, and use it');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$output->writeln('Downloading ' . ($this->program->asset() ?? 'mihrab') . ' …');
			$this->program->install();
			return Status::say($this->connection->connect(''), $output);
		} catch (MihrabException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
	}
}
