<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\OAuth\OAuthAdministration;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Audit\AuditChannel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'oauth:client:create', description: 'Zaregistruje OAuth klienta v účtu')]
final class OAuthClientCreateCommand extends Command
{
	public function __construct(
		private readonly OAuthAdministration $oauth,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('account', null, InputOption::VALUE_REQUIRED, 'ID účtu')
			->addOption('name', null, InputOption::VALUE_REQUIRED, 'Název aplikace')
			->addOption('confidential', null, InputOption::VALUE_NONE, 'Důvěrný klient se secretem (client_credentials)')
			->addOption('redirect-uri', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Redirect URI', [])
			->addOption('scope', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Scopes (výchozí všechny)', []);
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$scopes = (array) $input->getOption('scope');
		try {
			$result = $this->oauth->saveClient(new TenantContext((int) $input->getOption('account'), null, null, AuditChannel::Cli), null, [
				'name' => $input->getOption('name'),
				'confidential' => (bool) $input->getOption('confidential'),
				'redirectUris' => (array) $input->getOption('redirect-uri'),
				'scopes' => $scopes !== [] ? $scopes : OAuthAdministration::Scopes,
			]);
		} catch (ValidationFailed $e) {
			foreach ($e->errors as $error) {
				$output->writeln("<error>{$error->field}: {$error->code}</error>");
			}
			return self::FAILURE;
		}
		$output->writeln('client_id: ' . $result['client']->clientId);
		if ($result['secret'] !== null) {
			$output->writeln('client_secret: ' . $result['secret']);
		}
		return self::SUCCESS;
	}
}
