<?php

declare(strict_types=1);

namespace OCA\Mihrab\Command;

use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\MihrabException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Connect extends Command {
	public function __construct(
		private Connection $connection,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mihrab:connect')
			->setDescription('Use the Mihrab server at an address, or with none, look for one at the usual addresses')
			->addArgument('url', InputArgument::OPTIONAL, 'The address of `mihrab serve`, such as http://mihrab:3847')
			->addOption('program', null, InputOption::VALUE_NONE, 'Use the mihrab program on this machine instead of a server');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$url = $input->getOption('program') ? '' : ($input->getArgument('url') ?? $this->connection->find());
			if ($url === null) {
				$output->writeln('<error>No Mihrab server answers at the usual addresses.</error> Give its address: occ mihrab:connect http://…:3847');
				return 1;
			}
			return Status::say($this->connection->connect($url), $output);
		} catch (MihrabException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
	}
}
