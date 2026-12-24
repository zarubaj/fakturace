<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Infrastructure\Fixture\DemoSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(
	name: 'app:seed',
	description: 'Ukázková data: účet demo@example.invalid / demo-heslo-123, firma, 3 kontakty a faktury s platbami za N měsíců zpět',
)]
final class SeedCommand extends Command
{
	private const int DefaultMonths = 20;


	public function __construct(
		private readonly DemoSeeder $seeder,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('reset', null, InputOption::VALUE_NONE, 'Demo účet nejdřív smazat (včetně dokladů, plateb a PDF) a založit znovu');
		$this->addOption('months', null, InputOption::VALUE_REQUIRED, 'Historie faktur a plateb v měsících zpět od dneška (0 = bez dokladů)', (string) self::DefaultMonths);
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$months = $input->getOption('months');
		if (!is_string($months) || !preg_match('~^\d{1,3}$~D', $months)) {
			$output->writeln('<error>--months musí být nezáporné celé číslo.</error>');
			return self::INVALID;
		}
		if ($input->getOption('reset') === true && $this->seeder->delete()) {
			$output->writeln('Smazán demo účet ' . DemoSeeder::Email . '.');
		}
		if (!$this->seeder->seed((int) $months)) {
			$output->writeln('Demo účet už existuje (přegenerování: app:seed --reset).');
			return self::SUCCESS;
		}
		$output->writeln('Založen účet ' . DemoSeeder::Email . ' / ' . DemoSeeder::Password
			. ((int) $months > 0 ? " s historií faktur a plateb za $months měsíců" : ''));
		return self::SUCCESS;
	}
}
