<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Account\AddUserToAccountHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'user:add', description: 'Přidá uživatele do účtu (bez hesla vygeneruje dočasné)')]
final class UserAddCommand extends Command
{
	public function __construct(
		private readonly AddUserToAccountHandler $handler,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('account', null, InputOption::VALUE_REQUIRED, 'ID účtu')
			->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail uživatele')
			->addOption('password', null, InputOption::VALUE_REQUIRED, 'Heslo (min. 10 znaků)')
			->addOption('name', null, InputOption::VALUE_REQUIRED, 'Jméno');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$account = (int) $input->getOption('account');
		$email = (string) $input->getOption('email');
		if ($account < 1 || $email === '') {
			$output->writeln('<error>Zadejte --account=<id> a --email=<e-mail>.</error>');
			return self::INVALID;
		}
		try {
			$result = $this->handler->handle($account, $email, self::opt($input, 'password'), self::opt($input, 'name'));
		} catch (ValidationFailed $e) {
			foreach ($e->errors as $error) {
				$output->writeln("<error>{$error->field}: {$error->code}</error>");
			}
			return self::FAILURE;
		} catch (DomainError $e) {
			$output->writeln("<error>{$e->errorCode}</error>");
			return self::FAILURE;
		}
		$output->writeln(($result['created'] ? 'Uživatel založen' : 'Existující uživatel přidán') . " do účtu $account (ID uživatele {$result['userId']}).");
		if ($result['password'] !== null) {
			$output->writeln("Dočasné heslo: {$result['password']}");
		}
		return self::SUCCESS;
	}


	private static function opt(InputInterface $input, string $name): ?string
	{
		$value = $input->getOption($name);
		return is_string($value) && $value !== '' ? $value : null;
	}
}
