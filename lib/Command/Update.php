<?php

declare(strict_types=1);

namespace OCA\Mihrab\Command;

use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Updates;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Update extends Command {
	public function __construct(
		private Updates $updates,
		private Connection $connection,
		private Program $program,
		private Settings $settings,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mihrab:update')
			->setDescription('Update the app, and the mihrab program it keeps, to the newest versions')
			->addOption('check', null, InputOption::VALUE_NONE, 'Only say what there is');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$check = (bool)$input->getOption('check');
		try {
			$this->updates->look();
			$status = $this->connection->status();
			$mihrab = $status['connected'] ? $this->updates->newerThan('mihrab', $status['version']) : null;
			if (!$status['connected']) {
				$output->writeln("mihrab-cli is not connected: {$status['error']}");
			} elseif ($mihrab === null) {
				$output->writeln("mihrab-cli {$status['version']} is the newest");
			} elseif ($check || $this->settings->server() !== '' || !$this->program->installedByApp()) {
				$output->writeln("mihrab-cli $mihrab is out, and the {$status['kind']} is {$status['version']}. How it is updated: " . Updates::HOW);
			} else {
				$output->writeln("Downloading mihrab-cli $mihrab …");
				$output->writeln('<info>Updated</info> mihrab-cli to ' . $this->program->install());
			}

			// The app last: from then on the files are of another version than what is running.
			$app = $this->updates->app();
			$now = $this->updates->appVersion();
			if ($this->updates->fromStore()) {
				$output->writeln("The app is from Nextcloud's app store, which updates it: occ app:update mihrab");
			} elseif ($app === null) {
				$output->writeln("The app $now is the newest");
			} elseif ($check) {
				$output->writeln("The app $app is out, and this is $now. To update: occ mihrab:update");
			} else {
				$output->writeln('<info>Updated</info> the app to ' . $this->updates->updateApp());
			}
			return 0;
		} catch (MihrabException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
	}
}
