<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;
use App\Model\Mail\MailTemplateType;


final class MailInputs
{
	public const int MaxRecipients = 20;


	/** @return list<string> hodnoty typů šablon (parametr cesty a JSON Schema) */
	public static function templateTypes(): array
	{
		return MailTemplateType::values();
	}


	public static function settings(): ObjectShape
	{
		return S::object([
			'enabled' => S::bool()->default(true),
			'smtpHost' => S::string()->nullable()->description('SMTP server; povinný, když je odesílání zapnuté'),
			'smtpPort' => S::int(1, 65535)->default(587),
			'smtpEncryption' => S::enum(['none', 'ssl', 'tls'])->default('tls')->description('tls = STARTTLS (587), ssl = implicitní TLS (465)'),
			'smtpUsername' => S::string()->nullable(),
			'smtpPassword' => S::string()->nullable()->description('Heslo SMTP; prázdné nebo vynechané = ponechat uložené'),
			'clearPassword' => S::bool()->default(false)->description('Smazat uložené heslo'),
			'fromEmail' => S::email()->nullable()->description('E-mail odesílatele; povinný, když je odesílání zapnuté'),
			'fromName' => S::string()->nullable(),
			'replyTo' => S::email()->nullable(),
			'bccSelf' => S::bool()->default(false)->description('Skrytá kopie každého e-mailu odesílateli'),
		]);
	}


	public static function template(): ObjectShape
	{
		return S::object([
			'subject' => S::string()->required()->description('Předmět se zástupnými symboly {{klíč}}'),
			'bodyHtml' => S::longText()->required()->description('HTML tělo se zástupnými symboly'),
			'bodyText' => S::longText()->nullable()->description('Textová verze; prázdná = odvodí se z HTML'),
			'attachPdf' => S::bool()->default(true),
		]);
	}


	public static function preview(): ObjectShape
	{
		return S::object([
			'subject' => S::string()->nullable(),
			'bodyHtml' => S::longText()->nullable(),
			'bodyText' => S::longText()->nullable(),
			'invoiceId' => S::id()->nullable()->description('Faktura pro náhled; výchozí poslední vystavená'),
		]);
	}


	/** odeslání náhledu šablony (uložené nebo návrhu) na zadanou adresu */
	public static function previewSend(): ObjectShape
	{
		return S::object([
			'to' => S::email()->required()->description('Jen vlastní adresa: e-mail uživatele, odesílatel nebo Reply-To firmy'),
			'subject' => S::string()->nullable(),
			'bodyHtml' => S::longText()->nullable(),
			'bodyText' => S::longText()->nullable(),
			'invoiceId' => S::id()->nullable()->description('Faktura pro náhled; výchozí poslední vystavená'),
		]);
	}


	public static function send(): ObjectShape
	{
		return S::object([
			'templateType' => S::enum(MailTemplateType::values())->nullable()->description('Výchozí podle stavu dokladu'),
			'to' => S::listOf(S::email())->max(self::MaxRecipients)->description('Příjemci; výchozí fakturační e-maily kontaktu'),
			'cc' => S::listOf(S::email())->max(self::MaxRecipients),
			'bcc' => S::listOf(S::email())->max(self::MaxRecipients),
			'subject' => S::string()->nullable()->description('Přepis předmětu ze šablony'),
			'bodyHtml' => S::longText()->nullable()->description('Přepis HTML těla ze šablony'),
			'bodyText' => S::longText()->nullable()->description('Přepis textové verze (prázdná = z HTML)'),
			'attachPdf' => S::bool()->nullable()->description('Výchozí podle šablony'),
		]);
	}


	public static function markSent(): ObjectShape
	{
		return S::object([
			'sentAt' => S::date()->nullable()->description('Datum odeslání (výchozí dnes, ne dřív než vystavení)'),
			'note' => S::string()->nullable(),
		]);
	}


	public static function unlock(): ObjectShape
	{
		return S::object([
			'reason' => S::string()->nullable()->description('Důvod odemknutí (do historie)'),
		]);
	}


	public static function test(): ObjectShape
	{
		return S::object([
			'to' => S::email()->required()->description('Jen vlastní adresa: e-mail uživatele, odesílatel nebo Reply-To firmy'),
		]);
	}


	public static function prepare(): ObjectShape
	{
		return S::object([
			'templateType' => S::enum(MailTemplateType::values())->nullable(),
		]);
	}
}
