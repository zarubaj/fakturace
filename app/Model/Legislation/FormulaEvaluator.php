<?php

declare(strict_types=1);

namespace App\Model\Legislation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;


/**
 * Vzorec odvozené hodnoty („avg_wage * 0.35“, „vvz * wage_coefficient * 2.4“): čísla, klíče parametrů,
 * + − * / a závorky. Proměnné dodá resolver (hodnoty ke stejnému datu), výsledek se zaokrouhlí podle `round`.
 */
final class FormulaEvaluator
{
	/** @var list<string> */
	private array $tokens = [];

	private int $pos = 0;

	/** @var \Closure(string): BigDecimal */
	private \Closure $resolve;


	/** @param \Closure(string): BigDecimal $resolve */
	public function evaluate(string $formula, ?string $round, \Closure $resolve): BigDecimal
	{
		preg_match_all('~\d+(?:\.\d+)?|[a-z_][a-z0-9_.]*|[-+*/()]~', $formula, $m);
		if (preg_replace('~\s+~', '', $formula) !== implode('', $m[0])) {
			throw new \InvalidArgumentException("Neplatný vzorec: $formula");
		}
		$this->tokens = $m[0];
		$this->pos = 0;
		$this->resolve = $resolve;
		$value = $this->sum();
		if ($this->pos !== count($this->tokens)) {
			throw new \InvalidArgumentException("Neplatný vzorec: $formula");
		}
		return match ($round ?? 'none') {
			'ceil' => $value->toScale(0, RoundingMode::Ceiling),
			'floor' => $value->toScale(0, RoundingMode::Floor),
			'half_up' => $value->toScale(0, RoundingMode::HalfUp),
			'none' => $value->toScale(2, RoundingMode::HalfUp),
			default => throw new \InvalidArgumentException("Neznámé zaokrouhlení: $round"),
		};
	}


	private function sum(): BigDecimal
	{
		$value = $this->product();
		while (in_array($this->tokens[$this->pos] ?? null, ['+', '-'], true)) {
			$op = $this->tokens[$this->pos++];
			$right = $this->product();
			$value = $op === '+' ? $value->plus($right) : $value->minus($right);
		}
		return $value;
	}


	private function product(): BigDecimal
	{
		$value = $this->atom();
		while (in_array($this->tokens[$this->pos] ?? null, ['*', '/'], true)) {
			$op = $this->tokens[$this->pos++];
			$right = $this->atom();
			$value = $op === '*' ? $value->multipliedBy($right) : $value->dividedBy($right, 10, RoundingMode::HalfUp);
		}
		return $value;
	}


	private function atom(): BigDecimal
	{
		$token = $this->next() ?? throw new \InvalidArgumentException('Neúplný vzorec.');
		if ($token === '(') {
			$value = $this->sum();
			if ($this->next() !== ')') {
				throw new \InvalidArgumentException('Chybí závorka ve vzorci.');
			}
			return $value;
		}
		if (preg_match('~^\d~', $token)) {
			return BigDecimal::of($token);
		}
		if (preg_match('~^[a-z_]~', $token)) {
			return ($this->resolve)($token);
		}
		throw new \InvalidArgumentException("Neočekávaný symbol ve vzorci: $token");
	}


	private function next(): ?string
	{
		$token = array_key_exists($this->pos, $this->tokens) ? $this->tokens[$this->pos] : null;
		$this->pos++;
		return $token;
	}
}
