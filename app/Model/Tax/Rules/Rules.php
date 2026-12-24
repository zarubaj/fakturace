<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use App\Model\Company\LegalForm;


/** Výpočetní strategie s vlastní platností a právní formou – logika, která se mění jinak než hodnotou parametru. */
interface Rules
{
	/** první rok, pro který strategie platí (platí dál, dokud ji nenahradí novější) */
	public static function validFromYear(): int;


	/** právní forma, pro kterou strategie platí */
	public static function legalForm(): LegalForm;
}
