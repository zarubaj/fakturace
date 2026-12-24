<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Company\CreateCompanyHandler;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Audit\AuditChannel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'company:create', description: 'Založí firmu v účtu s výchozími číselníky')]
final class CompanyCreateCommand extends Command
{
	public function __construct(
		private readonly CreateCompanyHandler $handler,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('account', null, InputOption::VALUE_REQUIRED, 'ID účtu')
			->addOption('name', null, InputOption::VALUE_REQUIRED, 'Název / jméno')
			->addOption('ico', null, InputOption::VALUE_REQUIRED, 'IČO')
			->addOption('street', null, InputOption::VALUE_REQUIRED)
			->addOption('city', null, InputOption::VALUE_REQUIRED)
			->addOption('zip', null, InputOption::VALUE_REQUIRED);
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$values = [];
		foreach (['name', 'ico', 'street', 'city', 'zip'] as $key) {
			$values[$key] = $input->getOption($key);
		}
		try {
			$company = $this->handler->handle(new TenantContext((int) $input->getOption('account'), null, null, AuditChannel::Cli), $values);
		} catch (ValidationFailed $e) {
			foreach ($e->errors as $error) {
				$output->writeln("<error>{$error->field}: {$error->code}</error>");
			}
			return self::FAILURE;
		}
		$output->writeln("Firma {$company->name} založena (ID {$company->id}).");
		return self::SUCCESS;
	}
}
