<?php

declare(strict_types=1);

namespace App\Model\Legislation;


/**
 * Kontrola konfigurace legislativy: pro každý klíč a právní formu souvislá řada platností bez mezer a překryvů
 * (nahrazené záznamy se nepočítají), jen poslední záznam smí být bez konce, odkazy `supersedes` sedí, vzorce dávají
 * publikovanou hodnotu (závislosti vzorce pro každou formu záznamu).
 */
final class LegislationIntegrity
{
	/** @return list<string> popisy chyb (prázdné = v pořádku) */
	public static function check(LegislationRepository $repository): array
	{
		$errors = [];
		$all = $repository->all();
		$byKey = [];
		$ids = [];
		$seen = [];
		foreach ($all as $value) {
			foreach ($value->legalForms as $form) {
				if (isset($seen[$value->identity()][$form->value])) {
					$errors[] = "Duplicitní záznam {$value->identity()} ({$form->value})";
				}
				$seen[$value->identity()][$form->value] = true;
			}
			$ids[$value->identity()] = $value;
			if (!$value->superseded) {
				foreach ($value->legalForms as $form) {
					$byKey[$value->key . ' (' . $form->value . ')'][] = $value;
				}
			}
			if ($value->legalForms === []) {
				$errors[] = "{$value->identity()}: chybí legal_forms";
			}
			if ($value->validTo !== null && $value->validTo < $value->validFrom) {
				$errors[] = "{$value->identity()}: valid_to před valid_from";
			}
			if (trim($value->legalRef) === '') {
				$errors[] = "{$value->identity()}: chybí legal_ref";
			}
		}
		foreach ($all as $value) {
			if ($value->supersedes !== null) {
				$target = $ids[$value->supersedes] ?? null;
				if ($target === null || !$target->superseded || $target->key !== $value->key) {
					$errors[] = "{$value->identity()}: supersedes neodkazuje na nahrazený záznam stejného klíče";
				}
			}
			if ($value->superseded && !in_array($value->identity(), array_map(static fn(LegalValue $v): ?string => $v->supersedes, $all), true)) {
				$errors[] = "{$value->identity()}: superseded bez záznamu, který ho nahrazuje";
			}
		}
		foreach ($byKey as $key => $values) {
			usort($values, static fn(LegalValue $a, LegalValue $b): int => $a->validFrom <=> $b->validFrom);
			for ($i = 1; $i < count($values); $i++) {
				$prev = $values[$i - 1];
				$expected = $prev->validTo?->modify('+1 day')->format('Y-m-d');
				$from = $values[$i]->validFrom->format('Y-m-d');
				if ($expected === null || $expected > $from) {
					$errors[] = "$key: překryv {$prev->identity()} a {$values[$i]->identity()}";
				} elseif ($expected < $from) {
					$errors[] = "$key: mezera mezi {$prev->identity()} a {$values[$i]->identity()}";
				}
			}
		}
		$evaluator = new FormulaEvaluator;
		foreach ($all as $value) {
			if ($value->formula === null || is_array($value->value)) {
				continue;
			}
			foreach ($value->legalForms as $form) {
				try {
					$computed = $evaluator->evaluate($value->formula, $value->round, static fn(string $dep) => $repository->get($dep, $value->validFrom, $form)->decimal());
				} catch (MissingLegislation $e) {
					$errors[] = "{$value->identity()}: vzorec potřebuje {$e->key} ({$form->value})";
					continue;
				}
				if (!$computed->isEqualTo($value->decimal())) {
					$errors[] = "{$value->identity()}: vzorec {$value->formula} dává $computed, publikováno {$value->value}";
				}
			}
		}
		return $errors;
	}
}
