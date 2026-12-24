<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Nette\Utils\FileSystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'docs:data-model', description: 'Vygeneruje přehled tabulek z Doctrine metadat do docs/tech/datovy-model.md (mezi značky)')]
final class DataModelDocCommand extends Command
{
	private const string Start = '<!-- datovy-model:start -->';
	private const string End = '<!-- datovy-model:end -->';


	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly string $docFile,
	) {
		parent::__construct();
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$metadata = $this->em->getMetadataFactory()->getAllMetadata();
		usort($metadata, static fn(ClassMetadata $a, ClassMetadata $b) => strcmp($a->getTableName(), $b->getTableName()));
		$md = self::Start . "\n\n";
		foreach ($metadata as $meta) {
			if ($meta->isMappedSuperclass || $meta->isEmbeddedClass) {
				continue;
			}
			$md .= sprintf("### `%s`\n\n`%s`\n\n| Sloupec | Typ | NULL |\n| --- | --- | --- |\n", $meta->getTableName(), $meta->getName());
			foreach ($meta->fieldMappings as $field) {
				$md .= sprintf("| %s | %s%s | %s |\n", $field->columnName, $field->type, $field->length !== null ? "($field->length)" : '', $field->nullable ? 'ano' : '');
			}
			foreach ($meta->associationMappings as $assoc) {
				if ($assoc->isToOneOwningSide()) {
					$column = $assoc->joinColumns[0]->name;
					$md .= sprintf("| %s | FK → `%s` | %s |\n", $column, $this->em->getClassMetadata($assoc->targetEntity)->getTableName(), $assoc->joinColumns[0]->nullable !== false ? 'ano' : '');
				}
			}
			$md .= "\n";
		}
		$md .= self::End;
		$content = FileSystem::read($this->docFile);
		$start = strpos($content, self::Start);
		$end = strpos($content, self::End);
		if ($start === false || $end === false) {
			$output->writeln('<error>V souboru chybí značky ' . self::Start . ' / ' . self::End . '</error>');
			return self::FAILURE;
		}
		FileSystem::write($this->docFile, substr($content, 0, $start) . $md . substr($content, $end + strlen(self::End)));
		$output->writeln('Aktualizováno: ' . $this->docFile);
		return self::SUCCESS;
	}
}
