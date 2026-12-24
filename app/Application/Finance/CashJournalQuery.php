<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Schema\InputValidator;
use App\Application\Shared\DownloadFile;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Shared\Clock;


/** Peněžní deník za rok / měsíc / období s filtrem kategorie a účtu; export CSV pro účetní. */
final class CashJournalQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly CashJournalService $journal,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input FinanceInputs::journal() */
	public function handle(TenantContext $ctx, array $input = []): CashJournalDto
	{
		$ctx->requireScope('expenses:read');
		$v = InputValidator::validate(FinanceInputs::journal(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		[$from, $to] = $this->period($v);
		return $this->journal->build($company->getId(), $from, $to,
			isset($v['bankAccountId']) ? (int) $v['bankAccountId'] : null, isset($v['categoryId']) ? (int) $v['categoryId'] : null);
	}


	/** @param array<mixed> $input */
	public function csv(TenantContext $ctx, array $input = []): DownloadFile
	{
		$journal = $this->handle($ctx, $input);
		$out = fopen('php://temp', 'w+');
		\assert($out !== false);
		fwrite($out, "\u{FEFF}"); // BOM – Excel pozná UTF-8
		$header = ['Datum', 'Doklad', 'Číslo dodavatele', 'Protistrana', 'Popis', 'Kategorie', 'Příjem daňový', 'Příjem nedaňový',
			'Výdaj daňový', 'Výdaj nedaňový', 'Průběžná položka', 'Účet', 'K zařazení'];
		fputcsv($out, $header, ';', '"', '');
		$num = static fn(string $v): string => str_replace('.', ',', $v);
		// texty z výpisů a dokladů (protistrana, zpráva pro příjemce) řídí cizí lidé: =HYPERLINK(…) by Excel vykonal
		$text = static fn(?string $v): string => self::csvText($v ?? '');
		foreach ($journal->rows as $r) {
			fputcsv($out, [
				date('j. n. Y', (int) strtotime($r->date)), $text($r->documentNumber), $text($r->supplierNumber), $text($r->counterparty), $text($r->description), $text($r->categoryName),
				$num($r->incomeTaxable), $num($r->incomeNonTaxable), $num($r->expenseTaxable), $num($r->expenseNonTaxable), $num($r->transfer),
				$text($r->bankAccountName), $r->kind === 'uncategorized' ? ($r->direction === 'income' ? '' : '-') . $num($r->amount) : '',
			], ';', '"', '');
		}
		$t = $journal->totals;
		fputcsv($out, ['Celkem', '', '', '', '', '', $num($t->incomeTaxable), $num($t->incomeNonTaxable), $num($t->expenseTaxable),
			$num($t->expenseNonTaxable), $num($t->transfer), '', $num($t->uncategorizedAmount)], ';', '"', '');
		rewind($out);
		$content = (string) stream_get_contents($out);
		fclose($out);
		return new DownloadFile(sprintf('penezni-denik-%s-%s.csv', $journal->from, $journal->to), 'text/csv; charset=utf-8', $content);
	}


	/** buňka začínající =, +, -, @, tabulátorem nebo CR by se v tabulkovém procesoru vyhodnotila jako vzorec (OWASP CSV injection) */
	public static function csvText(string $value): string
	{
		return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
	}


	/**
	 * @param array<string, mixed> $v
	 * @return array{\DateTimeImmutable, \DateTimeImmutable}
	 */
	private function period(array $v): array
	{
		if (isset($v['from'], $v['to'])) {
			return [Formats::parseDate((string) $v['from'], 'from'), Formats::parseDate((string) $v['to'], 'to')];
		}
		$year = (int) ($v['year'] ?? $this->clock->today()->format('Y'));
		if (isset($v['month'])) {
			$from = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, (int) $v['month']));
			return [$from, $from->modify('last day of this month')];
		}
		return [new \DateTimeImmutable("$year-01-01"), new \DateTimeImmutable("$year-12-31")];
	}
}
