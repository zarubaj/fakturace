<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Infrastructure\OAuth\OAuthServerFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'oauth:keys', description: 'Vygeneruje klíče OAuth (RS256 + šifrovací) do config/keys')]
final class OAuthKeysCommand extends Command
{
	public function __construct(
		private readonly OAuthServerFactory $factory,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('force', null, InputOption::VALUE_NONE, 'Přepsat existující klíče (zneplatní všechny tokeny)');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$created = $this->factory->generateKeys((bool) $input->getOption('force'));
		$output->writeln($created ? 'Klíče jsou vygenerované v config/keys.' : 'Klíče už existují (--force je přepíše).');
		return self::SUCCESS;
	}
}
