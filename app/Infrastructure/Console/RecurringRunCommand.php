<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Recurring\RunRecurringDocumentsHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'recurring:run', description: 'Vystaví pravidelné doklady, kterým nastal den vystavení (z cronu jednou denně)')]
final class RecurringRunCommand extends Command
{
	public function __construct(
		private readonly RunRecurringDocumentsHandler $handler,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('date', null, InputOption::VALUE_REQUIRED, 'Den běhu YYYY-MM-DD (výchozí dnes podle Clock)')
			->addOption('company', null, InputOption::VALUE_REQUIRED, 'Jen jedna firma (ID)');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$date = $input->getOption('date');
		if ($date !== null && !preg_match('~^\d{4}-\d{2}-\d{2}$~D', (string) $date)) {
			$output->writeln('<error>Datum zadejte jako YYYY-MM-DD.</error>');
			return self::INVALID;
		}
		$company = $input->getOption('company');
		$result = $this->handler->handle($date === null ? null : new \DateTimeImmutable((string) $date), $company === null ? null : (int) $company);
		$output->writeln(sprintf('Šablon k vystavení: %d, vystaveno dokladů: %d, chyb: %d', $result['templates'], $result['issued'], $result['failed']));
		return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
	}
}
