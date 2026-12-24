<?php

declare(strict_types=1);

namespace App\Infrastructure\Legislation;

use App\Model\Company\LegalForm;
use App\Model\Legislation\FormulaEvaluator;
use App\Model\Legislation\LegalValue;
use App\Model\Legislation\LegislationRepository;
use App\Model\Legislation\MissingLegislation;
use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Nette\Neon\Neon;


/**
 * Legislativní parametry z config/legislation/cz/*.neon (data v repozitáři, změna = commit + revize).
 * Záznamy se cachují (Nette Cache), cache se zneplatní změnou kteréhokoli souboru.
 */
final class NeonLegislationRepository implements LegislationRepository
{
	/** @var list<LegalValue>|null */
	private ?array $records = null;

	/** @var array<string, list<LegalValue>> */
	private array $byKey = [];

	private ?Cache $cache;


	public function __construct(
		private readonly string $directory,
		?Storage $storage = null,
	) {
		$this->cache = $storage !== null ? new Cache($storage, 'legislation') : null;
	}


	public function get(string $key, \DateTimeImmutable $at, LegalForm $form): LegalValue
	{
		$this->load();
		$valid = array_values(array_filter($this->byKey[$key] ?? [], static fn(LegalValue $v): bool => $v->appliesTo($form) && $v->isValidAt($at)));
		if (count($valid) > 1) {
			throw new \LogicException("Legislativní parametr $key ({$form->value}) má k {$at->format('Y-m-d')} více platných záznamů.");
		}
		return $valid[0] ?? throw new MissingLegislation($key, $at);
	}


	public function all(): array
	{
		$this->load();
		return $this->records ?? [];
	}


	private function load(): void
	{
		if ($this->records !== null) {
			return;
		}
		$files = glob($this->directory . '/*.neon') ?: [];
		sort($files);
		$key = array_map(static fn(string $f): string => $f . ':' . filemtime($f), $files);
		$raw = $this->cache?->load($key, static fn(?array &$dependencies): array => self::parse($files, $dependencies))
			?? self::parse($files);
		/** @var list<array<string, mixed>> $raw */
		$records = [];
		foreach ($raw as $row) {
			$records[] = self::record($row);
		}
		$this->records = $records;
		foreach ($records as $record) {
			$this->byKey[$record->key][] = $record;
		}
		// odvozené hodnoty bez publikované hodnoty dopočítá vzorec (ke dni začátku platnosti)
		foreach ($records as $i => $record) {
			if ($record->formula !== null && $record->value === '') {
				$evaluator = new FormulaEvaluator;
				$value = (string) $evaluator->evaluate($record->formula, $record->round, fn(string $dep) => $this->get($dep, $record->validFrom, $record->legalForms[0])->decimal());
				$this->replace($i, new LegalValue($record->key, $value, $record->legalForms, $record->validFrom, $record->validTo, $record->legalRef, $record->sourceUrl,
					$record->note, $record->id, $record->formula, $record->round, $record->superseded, $record->supersedes));
			}
		}
	}


	private function replace(int $index, LegalValue $value): void
	{
		$records = $this->records ?? [];
		$old = $records[$index] ?? null;
		$records[$index] = $value;
		$this->records = array_values($records);
		foreach ($this->byKey[$value->key] as $i => $candidate) {
			if ($candidate === $old) {
				$this->byKey[$value->key][$i] = $value;
			}
		}
	}


	/**
	 * @param list<string> $files
	 * @param array<string, mixed>|null $dependencies
	 * @param-out array<string, mixed> $dependencies
	 * @return list<array<string, mixed>>
	 */
	private static function parse(array $files, ?array &$dependencies = null): array
	{
		$dependencies = [Cache::Files => $files];
		$rows = [];
		foreach ($files as $file) {
			$data = Neon::decodeFile($file);
			if (!is_array($data) || !array_is_list($data)) {
				throw new \UnexpectedValueException("$file: očekáván seznam záznamů.");
			}
			foreach ($data as $i => $row) {
				if (!is_array($row) || !isset($row['key'], $row['valid_from'], $row['legal_ref'])) {
					throw new \UnexpectedValueException("$file: záznam #$i musí mít key, valid_from a legal_ref.");
				}
				if (!array_key_exists('value', $row) && !array_key_exists('formula', $row)) {
					throw new \UnexpectedValueException("$file: záznam {$row['key']} nemá value ani formula.");
				}
				$forms = $row['legal_forms'] ?? null;
				if (!is_array($forms) || $forms === [] || array_filter($forms, static fn($f): bool => !is_string($f) || LegalForm::tryFrom($f) === null) !== []) {
					throw new \UnexpectedValueException("$file: záznam {$row['key']} musí mít legal_forms (individual, legal_entity).");
				}
				$rows[] = $row + ['file' => basename($file)];
			}
		}
		return $rows;
	}


	/** @param array<string, mixed> $row ověřený záznam z parse() */
	private static function record(array $row): LegalValue
	{
		$value = $row['published'] ?? $row['value'] ?? '';
		return new LegalValue(
			key: (string) $row['key'],
			value: is_array($value) ? array_map(self::scalar(...), $value) : self::scalar($value),
			legalForms: array_map(static fn(string $f): LegalForm => LegalForm::from($f), array_values(array_unique(array_map(strval(...), (array) $row['legal_forms'])))),
			validFrom: self::date($row['valid_from']),
			validTo: isset($row['valid_to']) ? self::date($row['valid_to']) : null,
			legalRef: (string) $row['legal_ref'],
			sourceUrl: isset($row['source_url']) ? (string) $row['source_url'] : null,
			note: isset($row['note']) ? (string) $row['note'] : null,
			id: isset($row['id']) ? (string) $row['id'] : null,
			formula: isset($row['formula']) ? (string) $row['formula'] : null,
			round: isset($row['round']) ? (string) $row['round'] : null,
			superseded: (bool) ($row['superseded'] ?? false),
			supersedes: isset($row['supersedes']) ? (string) $row['supersedes'] : null,
		);
	}


	private static function scalar(mixed $value): string
	{
		return match (true) {
			is_int($value), is_string($value) => (string) $value,
			is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
			default => throw new \UnexpectedValueException('Hodnota parametru musí být číslo nebo řetězec.'),
		};
	}


	private static function date(mixed $value): \DateTimeImmutable
	{
		$tz = new \DateTimeZone('Europe/Prague');
		if ($value instanceof \DateTimeInterface) {
			return new \DateTimeImmutable($value->format('Y-m-d'), $tz);
		}
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value, $tz);
		return $date !== false ? $date : throw new \UnexpectedValueException("Neplatné datum $value (YYYY-MM-DD).");
	}
}
