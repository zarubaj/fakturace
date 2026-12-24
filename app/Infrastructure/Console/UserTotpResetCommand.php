<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Account\ResetTotpHandler;
use App\Model\Shared\NotFound;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'user:totp-reset', description: 'Vypne uživateli dvoufázové ověření (ztracený telefon i záložní kódy)')]
final class UserTotpResetCommand extends Command
{
	public function __construct(
		private readonly ResetTotpHandler $handler,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail uživatele');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$email = (string) $input->getOption('email');
		if ($email === '') {
			$output->writeln('<error>Zadejte --email=<e-mail>.</error>');
			return self::INVALID;
		}
		try {
			$reset = $this->handler->handle($email);
		} catch (NotFound) {
			$output->writeln("<error>Uživatel $email neexistuje.</error>");
			return self::FAILURE;
		}
		$output->writeln($reset
			? "Dvoufázové ověření uživatele $email je vypnuté, záložní kódy smazané. Passkey zůstávají."
			: "Uživatel $email dvoufázové ověření zapnuté nemá.");
		return self::SUCCESS;
	}
}
