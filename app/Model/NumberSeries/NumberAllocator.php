<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;

use App\Model\Shared\DomainError;


/**
 * Přidělení čísla dokladu. Období čítače se odvozuje z data vystavení dokladu, ne z dneška –
 * doklad s datem 31. 12. 2025 vystavený v lednu 2026 dostane další číslo řady 2025.
 * Musí běžet v transakci vystavení (zámek čítače); selhání vystavení číslo nespotřebuje.
 */
final class NumberAllocator
{
	private const int MaxAttempts = 1000;


	public function __construct(
		private readonly NumberSeriesCounterStore $store,
	) {
	}


	/** @throws DomainError */
	public function allocate(NumberSeries $series, \DateTimeImmutable $issueDate, ?string $manualNumber = null): DocumentNumber
	{
		if (!$series->isActive()) {
			throw new DomainError('number_series.inactive');
		}
		$format = $series->numberFormat();
		$periodKey = $series->periodKey($issueDate);
		$companyId = $series->getCompany()->getId();
		$last = $this->store->lock($series->getId(), $periodKey);

		if ($manualNumber !== null && $manualNumber !== '') {
			$manualNumber = trim($manualNumber);
			if (!$format->matchesDate($manualNumber, $issueDate)) {
				throw new DomainError('number_series.manual.format_mismatch', ['format' => $series->getFormat()]);
			}
			if ($this->store->isNumberTaken($companyId, $manualNumber)) {
				throw new DomainError('number_series.manual.taken', ['number' => $manualNumber]);
			}
			$sequence = $format->parse($manualNumber)['sequence'] ?? 0;
			// další doklad navazuje na ručně zadané číslo
			$this->store->save($series->getId(), $periodKey, max($last, $sequence));
			return new DocumentNumber($manualNumber, NumberFormat::variableSymbolOf($manualNumber), $series->getId(), $periodKey, $sequence);
		}

		$next = $last;
		for ($attempt = 0; $attempt < self::MaxAttempts; $attempt++) {
			$next++;
			$number = $format->format($next, $issueDate);
			// číslo mohl obsadit ručně zadaný doklad – přeskočit
			if (!$this->store->isNumberTaken($companyId, $number)) {
				$this->store->save($series->getId(), $periodKey, $next);
				return new DocumentNumber($number, NumberFormat::variableSymbolOf($number), $series->getId(), $periodKey, $next);
			}
		}
		throw new DomainError('number_series.exhausted');
	}


	/**
	 * Číslo převzaté z jiného systému (migrace dokladů): odpovídá-li formátu řady a období data vystavení,
	 * posune čítač období tak, aby další doklad navázal (nikdy zpět). Běží v transakci importu (zámek čítače).
	 * @return bool true = číslo patří řadě
	 */
	public function registerExternal(NumberSeries $series, \DateTimeImmutable $issueDate, string $number): bool
	{
		$format = $series->numberFormat();
		if (!$format->matchesDate($number, $issueDate)) {
			return false;
		}
		$sequence = $format->parse($number)['sequence'] ?? 0;
		$periodKey = $series->periodKey($issueDate);
		$last = $this->store->lock($series->getId(), $periodKey);
		if ($sequence > $last) {
			$this->store->save($series->getId(), $periodKey, $sequence);
		}
		return true;
	}


	/**
	 * Vrácení čísla smazaného dokladu: jen poslední přidělené číslo období (čítač se sníží o 1, další doklad ho
	 * dostane znovu). Běží v transakci smazání (zámek čítače).
	 * @throws DomainError invoice.delete.not_last
	 */
	public function release(NumberSeries $series, \DateTimeImmutable $issueDate, string $number): void
	{
		$format = $series->numberFormat();
		$periodKey = $series->periodKey($issueDate);
		$sequence = $format->matchesDate($number, $issueDate) ? ($format->parse($number)['sequence'] ?? null) : null;
		$last = $this->store->lock($series->getId(), $periodKey);
		if ($sequence === null || $sequence !== $last) {
			throw new DomainError('invoice.delete.not_last', ['number' => $number]);
		}
		$this->store->save($series->getId(), $periodKey, $last - 1);
	}


	/** Náhled příštího čísla bez rezervace (UI potvrzení vystavení, PreviewNextNumber). */
	public function preview(NumberSeries $series, \DateTimeImmutable $issueDate): string
	{
		$format = $series->numberFormat();
		$next = $this->store->peek($series->getId(), $series->periodKey($issueDate)) ?? 0;
		$companyId = $series->getCompany()->getId();
		for ($attempt = 0; $attempt < self::MaxAttempts; $attempt++) {
			$next++;
			$number = $format->format($next, $issueDate);
			if (!$this->store->isNumberTaken($companyId, $number)) {
				return $number;
			}
		}
		throw new DomainError('number_series.exhausted');
	}


	/**
	 * Navázání na předchozí systém: poslední použité pořadí pro období. Jen pokud řada v tomto období
	 * ještě nemá přidělené číslo.
	 */
	public function setLastNumber(NumberSeries $series, string $periodKey, int $lastNumber): void
	{
		$date = self::periodStart($series->getResetPeriod(), $periodKey);
		$format = $series->numberFormat();
		if ($lastNumber < 0 || $lastNumber >= $format->maxSequence()) {
			throw new DomainError('number_series.last_number.range', ['max' => $format->maxSequence() - 1]);
		}
		$this->store->lock($series->getId(), $periodKey);
		if ($this->store->hasAllocatedNumbers($series->getId(), $format->periodSqlRegex($date, $series->getResetPeriod()))) {
			throw new DomainError('number_series.last_number.already_used');
		}
		$this->store->save($series->getId(), $periodKey, $lastNumber);
	}


	/** @throws DomainError */
	public static function periodStart(ResetPeriod $period, string $periodKey): \DateTimeImmutable
	{
		$date = match ($period) {
			ResetPeriod::Year => preg_match('~^\d{4}$~D', $periodKey) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $periodKey . '-01-01') : false,
			ResetPeriod::Month => preg_match('~^\d{4}-\d{2}$~D', $periodKey) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $periodKey . '-01') : false,
			ResetPeriod::Never => $periodKey === 'all' ? new \DateTimeImmutable('2000-01-01') : false,
		};
		if ($date === false) {
			throw new DomainError('number_series.period_invalid', ['period' => $periodKey]);
		}
		return $date;
	}
}
