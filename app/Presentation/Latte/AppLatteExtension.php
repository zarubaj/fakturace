<?php

declare(strict_types=1);

namespace App\Presentation\Latte;

use App\Presentation\Format\DateFormatter;
use App\Presentation\Format\MoneyFormatter;
use App\Presentation\UI\Icons;
use Latte\Extension;
use Latte\Runtime\Html;


/**
 * Filtry |money:'CZK', |czk (bez haléřů u celých Kč), |percent, |quantity, |date, |dateTime, |htmlDocument;
 * funkce icon('name').
 */
final class AppLatteExtension extends Extension
{
	public function __construct(
		private readonly MoneyFormatter $money,
	) {
	}


	public function getFilters(): array
	{
		return [
			'money' => fn(?string $amount, string $currency = 'CZK'): string => $amount === null ? '' : $this->money->format($amount, $currency),
			'czk' => fn(?string $amount): string => $amount === null ? '' : $this->money->format($amount, 'CZK', MoneyFormatter::scaleOf($amount)),
			'percent' => MoneyFormatter::percent(...),
			'quantity' => MoneyFormatter::quantity(...),
			'date' => DateFormatter::date(...),
			'dateTime' => DateFormatter::dateTime(...),
			// hotový HTML dokument (vyrenderovaný e-mail) do srcdoc="…": Latte od 3.1.8 escapuje řetězec v srcdoc jako
			// text dokumentu (dvakrát), HTML se mu musí předat jako Html – v atributu se pak escapuje jen jednou
			'htmlDocument' => static fn(string $html): Html => new Html($html),
		];
	}


	public function getFunctions(): array
	{
		return [
			'icon' => Icons::render(...),
		];
	}
}
