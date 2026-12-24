<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Model\Document\DocumentRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'document:verify-integrity', description: 'Přepočítá content_hash vystavených dokladů a porovná s uloženým')]
final class VerifyIntegrityCommand extends Command
{
	public function __construct(
		private readonly DocumentRepository $documents,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('document', null, InputOption::VALUE_REQUIRED, 'ID dokladu');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$ids = $input->getOption('document') !== null ? [(int) $input->getOption('document')] : $this->documents->issuedIds();
		$failed = 0;
		foreach ($ids as $id) {
			$document = $this->documents->getById($id);
			if ($document->verifyIntegrity() === false) {
				$failed++;
				$output->writeln("<error>Doklad $id ({$document->getNumber()}): hash nesouhlasí</error>");
			}
		}
		$output->writeln(count($ids) . ' dokladů ověřeno, nesouhlasí: ' . $failed);
		return $failed === 0 ? self::SUCCESS : self::FAILURE;
	}
}
