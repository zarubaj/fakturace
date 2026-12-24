<?php

declare(strict_types=1);

namespace App\Model\Bank;


/**
 * Parser jednoho formátu bankovního výpisu (ABO/GPC, později CSV, XML camt.053 …). Nový formát = nová implementace
 * zaregistrovaná jako služba; výběr podle kódu formátu nebo autodetekcí (detect) obstará BankStatementReader.
 */
interface StatementParser
{
	/** stabilní kód formátu pro API a uložený import (např. „abo“) */
	public function format(): string;


	/** rozpozná formát podle obsahu souboru (a případně názvu) – levná kontrola bez úplného parsování */
	public function detect(string $content, string $filename): bool;


	/**
	 * Soubor může obsahovat více výpisů (např. více účtů v jednom ABO).
	 * @return non-empty-list<ParsedStatement>
	 * @throws StatementParseError
	 */
	public function parse(string $content): array;
}
