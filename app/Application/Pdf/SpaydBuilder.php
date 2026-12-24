<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Application\Invoice\InvoiceDto;
use Nette\Utils\Strings;
use Sunfox\Spayd\Spayd;


/**
 * Řetězec QR platby (SPAYD 1.0): ACC (IBAN[+BIC]), AM, CC, X-VS, MSG (číslo dokladu), volitelně X-KS, X-SS, DT.
 * Bez IBAN se QR negeneruje (null). Klíče řadí knihovna abecedně, CRC32 se nepřidává.
 */
final class SpaydBuilder
{
	public static function forInvoice(InvoiceDto $invoice): ?string
	{
		$iban = $invoice->supplier->iban;
		// opravný daňový doklad (záporná částka) platbu odběratele nečeká – QR jen u kladné částky k úhradě
		if (!$invoice->showQr || $iban === null || $iban === '' || $invoice->isCorrection() || str_starts_with($invoice->total, '-')) {
			return null;
		}
		return self::build(
			iban: $iban,
			bic: $invoice->supplier->bic,
			amount: $invoice->total,
			currency: $invoice->currency,
			variableSymbol: $invoice->variableSymbol,
			message: $invoice->number ?? '',
			constantSymbol: $invoice->constantSymbol,
			specificSymbol: $invoice->specificSymbol,
			dueDate: $invoice->dueDate,
		);
	}


	public static function build(
		string $iban,
		?string $bic,
		string $amount,
		string $currency,
		?string $variableSymbol,
		string $message,
		?string $constantSymbol = null,
		?string $specificSymbol = null,
		?string $dueDate = null,
	): string {
		$spayd = new Spayd;
		$spayd->appendCRC32 = false;
		$spayd->add('ACC', strtoupper(str_replace(' ', '', $iban)) . ($bic !== null && $bic !== '' ? '+' . strtoupper($bic) : ''));
		$spayd->add('AM', $amount);
		$spayd->add('CC', $currency);
		if ($variableSymbol !== null && $variableSymbol !== '') {
			$spayd->add('X-VS', $variableSymbol);
		}
		if ($constantSymbol !== null && $constantSymbol !== '') {
			$spayd->add('X-KS', $constantSymbol);
		}
		if ($specificSymbol !== null && $specificSymbol !== '') {
			$spayd->add('X-SS', $specificSymbol);
		}
		if ($dueDate !== null && preg_match('~^\d{4}-\d{2}-\d{2}$~D', $dueDate)) {
			$spayd->add('DT', str_replace('-', '', $dueDate));
		}
		$message = self::message($message);
		if ($message !== '') {
			$spayd->add('MSG', $message);
		}
		return $spayd->generate();
	}


	/** MSG: bez diakritiky, velká písmena, jen povolené znaky SPAYD, max. 60 znaků */
	public static function message(string $text): string
	{
		$ascii = strtoupper(Strings::toAscii($text));
		$ascii = (string) preg_replace('~[^0-9A-Z $%+\-./:]~', '', $ascii);
		$ascii = (string) preg_replace('~ {2,}~', ' ', $ascii);
		return trim(substr(trim($ascii), 0, 60));
	}
}
