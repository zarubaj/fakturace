<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Pdf\RegenerateDocumentPdfHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'pdf:regenerate', description: 'Vytvoří PDF dokladů znovu ze snapshotu v DB (--missing chybějící, --document=<id> vynutí jeden)')]
final class PdfRegenerateCommand extends Command
{
	public function __construct(
		private readonly RegenerateDocumentPdfHandler $handler,
	) {
		parent::__construct();
	}


	protected function configure(): void
	{
		$this->addOption('missing', null, InputOption::VALUE_NONE, 'Jen doklady, jejichž soubor chybí')
			->addOption('document', null, InputOption::VALUE_REQUIRED, 'ID dokladu (vynutí regeneraci)');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$document = $input->getOption('document');
		if ($document === null && !$input->getOption('missing')) {
			$output->writeln('<error>Zadejte --missing nebo --document=<id>.</error>');
			return self::INVALID;
		}
		$done = $this->handler->handle($document === null ? null : (int) $document, onlyMissing: $document === null);
		$output->writeln('Vygenerováno PDF: ' . count($done) . ($done !== [] ? ' (doklady ' . implode(', ', $done) . ')' : ''));
		return self::SUCCESS;
	}
}
