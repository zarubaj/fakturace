<?php

declare(strict_types=1);

namespace App\Model\Mail;


/**
 * Výchozí texty šablon (česky, jako ostatní výchozí číselníky firmy v CompanyDefaults). Firma je dostane při
 * založení a kdykoli obnoví tlačítkem; firma bez uloženého záznamu je používá přímo. Zástupné symboly viz
 * Application\Mail\MailTemplateRenderer.
 *
 * HTML je „e-mailové“: tabulkový layout do 600 px, inline styly, bez <style> a externích obrázků (klienti je
 * blokují), barevná hlavička s názvem firmy, zvýrazněný box s částkou a splatností, tabulka položek, QR platba
 * (vložený obrázek) a patička s kontaktem. Šablona je fragment bez <html>/<body> (WYSIWYG editor by obal zahodil);
 * do celého dokumentu ji obalí MailTemplateRenderer. Textová verze je napsaná zvlášť (klienti bez HTML).
 */
final class MailTemplateDefaults
{
	private const string Indigo = '#4f46e5';
	private const string IndigoLight = '#eef2ff';
	private const string Emerald = '#059669';
	private const string EmeraldLight = '#ecfdf5';
	private const string Amber = '#d97706';
	private const string AmberLight = '#fffbeb';
	private const string Zinc = '#52525b';
	private const string ZincLight = '#f4f4f5';


	public static function content(MailTemplateType $type): MailTemplateContent
	{
		return match ($type) {
			MailTemplateType::InvoiceIssued => new MailTemplateContent(
				'Faktura {{invoice.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Indigo,
					accentLight: self::IndigoLight,
					badge: '✉',
					title: 'Faktura {{invoice.number}}',
					lead: 'Dobrý den,<br>v příloze posíláme fakturu <strong>{{invoice.number}}</strong>. Platbu prosím poukažte na účet níže s uvedeným variabilním symbolem.',
					highlight: [['K úhradě', '{{invoice.total}}', true], ['Splatnost', '{{invoice.due_date}}', false], ['Variabilní symbol', '{{invoice.variable_symbol}}', false]],
					details: [['Číslo účtu', '{{invoice.bank_account}}'], ['IBAN', '{{invoice.iban}}'], ['Vystaveno', '{{invoice.issue_date}}'], ['Odběratel', '{{customer.name}}']],
					items: true,
					qr: true,
					closing: 'Děkujeme za spolupráci.',
				),
				<<<'TEXT'
				Dobrý den,

				v příloze posíláme fakturu {{invoice.number}} na částku {{invoice.total}} se splatností {{invoice.due_date}}.

				Platební údaje:
				- číslo účtu: {{invoice.bank_account}}
				- IBAN: {{invoice.iban}}
				- variabilní symbol: {{invoice.variable_symbol}}

				Položky:
				{{items}}

				{{qr}}

				Děkujeme za spolupráci.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::InvoicePaid => new MailTemplateContent(
				'Potvrzení úhrady faktury {{invoice.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Emerald,
					accentLight: self::EmeraldLight,
					badge: '✓',
					title: 'Faktura {{invoice.number}} je uhrazena',
					lead: 'Dobrý den,<br>potvrzujeme přijetí úhrady faktury <strong>{{invoice.number}}</strong>. Děkujeme!',
					highlight: [['Uhrazeno', '{{invoice.paid_amount}}', true], ['Datum úhrady', '{{invoice.paid_date}}', false], ['Variabilní symbol', '{{invoice.variable_symbol}}', false]],
					details: [['Vystaveno', '{{invoice.issue_date}}'], ['Odběratel', '{{customer.name}}']],
					items: false,
					closing: 'Těšíme se na další spolupráci.',
				),
				<<<'TEXT'
				Dobrý den,

				potvrzujeme přijetí úhrady faktury {{invoice.number}} ve výši {{invoice.paid_amount}} dne {{invoice.paid_date}}.

				Děkujeme a těšíme se na další spolupráci.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::PaymentReminder => new MailTemplateContent(
				'Upomínka: faktura {{invoice.number}} po splatnosti ({{invoice.days_overdue}} dní)',
				self::layout(
					accent: self::Amber,
					accentLight: self::AmberLight,
					badge: '!',
					title: 'Upomínka k faktuře {{invoice.number}}',
					lead: 'Dobrý den,<br>dovolujeme si připomenout, že faktura <strong>{{invoice.number}}</strong> byla splatná <strong>{{invoice.due_date}}</strong>, tedy před {{invoice.days_overdue}} dny. Pokud jste ji už uhradili, považujte prosím tuto zprávu za bezpředmětnou.',
					highlight: [['Zbývá uhradit', '{{invoice.remaining}}', true], ['Splatnost', '{{invoice.due_date}}', false], ['Po splatnosti', '{{invoice.days_overdue}} dní', false]],
					details: [['Číslo účtu', '{{invoice.bank_account}}'], ['IBAN', '{{invoice.iban}}'], ['Variabilní symbol', '{{invoice.variable_symbol}}'], ['Celkem', '{{invoice.total}}']],
					items: true,
					qr: true,
					closing: 'Fakturu pro jistotu znovu přikládáme. Děkujeme za brzkou úhradu.',
				),
				<<<'TEXT'
				Dobrý den,

				dovolujeme si připomenout, že faktura {{invoice.number}} na částku {{invoice.total}} byla splatná {{invoice.due_date}},
				tedy před {{invoice.days_overdue}} dny. K úhradě zbývá {{invoice.remaining}}.

				Platební údaje:
				- číslo účtu: {{invoice.bank_account}}
				- IBAN: {{invoice.iban}}
				- variabilní symbol: {{invoice.variable_symbol}}

				{{qr}}

				Pokud jste fakturu už uhradili, považujte prosím tuto zprávu za bezpředmětnou. Fakturu pro jistotu znovu přikládáme.

				Děkujeme za brzkou úhradu.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::InvoiceCancelled => new MailTemplateContent(
				'Storno faktury {{invoice.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Zinc,
					accentLight: self::ZincLight,
					badge: '✕',
					title: 'Faktura {{invoice.number}} byla stornována',
					lead: 'Dobrý den,<br>oznamujeme, že faktura <strong>{{invoice.number}}</strong> ze dne {{invoice.issue_date}} byla stornována. Fakturu prosím neproplácejte; případnou náhradní fakturu pošleme zvlášť.',
					highlight: [['Stornovaná částka', '{{invoice.total}}', true], ['Důvod', '{{invoice.cancelled_reason}}', false]],
					details: [['Variabilní symbol', '{{invoice.variable_symbol}}'], ['Odběratel', '{{customer.name}}']],
					items: false,
					closing: 'Omlouváme se za případné komplikace.',
				),
				<<<'TEXT'
				Dobrý den,

				oznamujeme, že faktura {{invoice.number}} ze dne {{invoice.issue_date}} na částku {{invoice.total}} byla stornována.
				Důvod: {{invoice.cancelled_reason}}

				Fakturu prosím neproplácejte; případnou náhradní fakturu pošleme zvlášť. Omlouváme se za případné komplikace.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
				attachPdf: false,
			),
			MailTemplateType::ProformaIssued => new MailTemplateContent(
				'Výzva k úhradě {{invoice.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Indigo,
					accentLight: self::IndigoLight,
					badge: '✉',
					title: 'Výzva k úhradě {{invoice.number}}',
					lead: 'Dobrý den,<br>v příloze posíláme výzvu k úhradě <strong>{{invoice.number}}</strong>{{document.period_note}}. Platbu prosím poukažte na účet níže s uvedeným variabilním symbolem. <strong>{{proforma.after_payment}}</strong>',
					highlight: [['K úhradě', '{{invoice.total}}', true], ['Splatnost', '{{invoice.due_date}}', false], ['Variabilní symbol', '{{invoice.variable_symbol}}', false]],
					details: [['Číslo účtu', '{{invoice.bank_account}}'], ['IBAN', '{{invoice.iban}}'], ['Vystaveno', '{{invoice.issue_date}}'], ['Odběratel', '{{customer.name}}']],
					items: true,
					qr: true,
					closing: 'Výzva k úhradě není daňový doklad. Děkujeme za spolupráci.',
				),
				<<<'TEXT'
				Dobrý den,

				v příloze posíláme výzvu k úhradě {{invoice.number}}{{document.period_note}} na částku {{invoice.total}} se splatností {{invoice.due_date}}.
				{{proforma.after_payment}}

				Platební údaje:
				- číslo účtu: {{invoice.bank_account}}
				- IBAN: {{invoice.iban}}
				- variabilní symbol: {{invoice.variable_symbol}}

				Položky:
				{{items}}

				{{qr}}

				Výzva k úhradě není daňový doklad. Děkujeme za spolupráci.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::ProformaReminder => new MailTemplateContent(
				'Připomínka: výzva k úhradě {{invoice.number}} po splatnosti',
				self::layout(
					accent: self::Amber,
					accentLight: self::AmberLight,
					badge: '!',
					title: 'Připomínka výzvy k úhradě {{invoice.number}}',
					lead: 'Dobrý den,<br>dovolujeme si připomenout výzvu k úhradě <strong>{{invoice.number}}</strong>{{document.period_note}}, která byla splatná <strong>{{invoice.due_date}}</strong>. Pokud jste ji už uhradili, považujte prosím tuto zprávu za bezpředmětnou. {{proforma.after_payment}}',
					highlight: [['Zbývá uhradit', '{{invoice.remaining}}', true], ['Splatnost', '{{invoice.due_date}}', false], ['Po splatnosti', '{{invoice.days_overdue}} dní', false]],
					details: [['Číslo účtu', '{{invoice.bank_account}}'], ['IBAN', '{{invoice.iban}}'], ['Variabilní symbol', '{{invoice.variable_symbol}}'], ['Celkem', '{{invoice.total}}']],
					items: true,
					qr: true,
					closing: 'Výzvu pro jistotu znovu přikládáme. Děkujeme.',
				),
				<<<'TEXT'
				Dobrý den,

				dovolujeme si připomenout výzvu k úhradě {{invoice.number}}{{document.period_note}} na částku {{invoice.total}}, která byla splatná {{invoice.due_date}}.
				K úhradě zbývá {{invoice.remaining}}. {{proforma.after_payment}}

				Platební údaje:
				- číslo účtu: {{invoice.bank_account}}
				- IBAN: {{invoice.iban}}
				- variabilní symbol: {{invoice.variable_symbol}}

				{{qr}}

				Pokud jste výzvu už uhradili, považujte prosím tuto zprávu za bezpředmětnou. Děkujeme.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::ProformaCancelled => new MailTemplateContent(
				'Zrušení výzvy k úhradě {{invoice.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Zinc,
					accentLight: self::ZincLight,
					badge: '✕',
					title: 'Výzva k úhradě {{invoice.number}} je zrušená',
					lead: 'Dobrý den,<br>oznamujeme, že výzva k úhradě <strong>{{invoice.number}}</strong> ze dne {{invoice.issue_date}} byla zrušena. <strong>Výzvu prosím neplaťte.</strong>',
					highlight: [['Zrušená částka', '{{invoice.total}}', true], ['Variabilní symbol', '{{invoice.variable_symbol}}', false]],
					details: [['Odběratel', '{{customer.name}}'], ['Důvod', '{{invoice.cancelled_reason}}']],
					items: false,
					closing: 'Omlouváme se za případné komplikace.',
				),
				<<<'TEXT'
				Dobrý den,

				oznamujeme, že výzva k úhradě {{invoice.number}} ze dne {{invoice.issue_date}} na částku {{invoice.total}} byla zrušena.
				Výzvu prosím neplaťte. {{invoice.cancelled_reason}}

				Omlouváme se za případné komplikace.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
				attachPdf: false,
			),
			MailTemplateType::InvoiceFromProforma => new MailTemplateContent(
				'{{document.type_label}} {{invoice.number}} k výzvě {{proforma.number}} – {{supplier.name}}',
				self::layout(
					accent: self::Emerald,
					accentLight: self::EmeraldLight,
					badge: '✓',
					title: '{{document.type_label}} {{invoice.number}}',
					lead: 'Dobrý den,<br>děkujeme za úhradu výzvy k úhradě <strong>{{proforma.number}}</strong>. V příloze posíláme doklad <strong>{{document.type_label}} {{invoice.number}}</strong>{{document.period_note}}. Doklad je uhrazený, nic dalšího neplaťte.',
					highlight: [['Uhrazeno', '{{invoice.paid_amount}}', true], ['Datum úhrady', '{{invoice.paid_date}}', false], ['Variabilní symbol', '{{invoice.variable_symbol}}', false]],
					details: [['Vystaveno', '{{invoice.issue_date}}'], ['Odběratel', '{{customer.name}}']],
					items: true,
					closing: 'Děkujeme za spolupráci.',
				),
				<<<'TEXT'
				Dobrý den,

				děkujeme za úhradu výzvy k úhradě {{proforma.number}}. V příloze posíláme doklad {{document.type_label}} {{invoice.number}}{{document.period_note}}.
				Uhrazeno {{invoice.paid_amount}} dne {{invoice.paid_date}} – nic dalšího neplaťte.

				Položky:
				{{items}}

				Děkujeme za spolupráci.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
			MailTemplateType::CorrectionIssued => new MailTemplateContent(
				'Opravný daňový doklad {{invoice.number}} k faktuře {{correction.original_number}} – {{supplier.name}}',
				self::layout(
					accent: self::Zinc,
					accentLight: self::ZincLight,
					badge: '±',
					title: 'Opravný daňový doklad {{invoice.number}}',
					lead: 'Dobrý den,<br>v příloze posíláme opravný daňový doklad <strong>{{invoice.number}}</strong> k faktuře <strong>{{correction.original_number}}</strong>. Důvod opravy: {{correction.reason}}.',
					highlight: [['Oprava celkem', '{{invoice.total}}', true], ['Z toho DPH', '{{invoice.vat_total}}', false], ['Datum opravy', '{{invoice.taxable_supply_date}}', false]],
					details: [['Opravovaná faktura', '{{correction.original_number}}'], ['Vystaveno', '{{invoice.issue_date}}'], ['Odběratel', '{{customer.name}}']],
					items: true,
					closing: 'Rozdíl vám vrátíme na účet nebo započteme, nic neplaťte. Děkujeme za spolupráci.',
				),
				<<<'TEXT'
				Dobrý den,

				v příloze posíláme opravný daňový doklad {{invoice.number}} k faktuře {{correction.original_number}}.
				Důvod opravy: {{correction.reason}}
				Oprava celkem {{invoice.total}}, z toho DPH {{invoice.vat_total}}, datum opravy {{invoice.taxable_supply_date}}.

				Položky:
				{{items}}

				Rozdíl vám vrátíme na účet nebo započteme, nic neplaťte. Děkujeme za spolupráci.

				{{supplier.name}}
				{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				TEXT,
			),
		};
	}


	/**
	 * @param list<array{string, string, bool}> $highlight popisek, hodnota, zvýraznit (velké písmo)
	 * @param list<array{string, string}> $details popisek, hodnota
	 * @param bool $qr blok s QR platbou ({{qr}} – vloží se jen u dokladu s IBAN a QR na způsobu úhrady)
	 */
	private static function layout(
		string $accent,
		string $accentLight,
		string $badge,
		string $title,
		string $lead,
		array $highlight,
		array $details,
		bool $items,
		string $closing,
		bool $qr = false,
	): string {
		$font = 'font-family:Arial,Helvetica,sans-serif;';
		$highlightCells = '';
		foreach ($highlight as [$label, $value, $big]) {
			$highlightCells .= '<td style="padding:16px 20px;vertical-align:top;' . $font . '">'
				. '<div style="font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:' . $accent . '">' . $label . '</div>'
				. '<div style="margin-top:4px;font-size:' . ($big ? '24px' : '15px') . ';font-weight:bold;color:#18181b">' . $value . '</div>'
				. '</td>';
		}
		$detailsTable = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0">§ROWS§</table>';
		$detailsBlock = $qr
			? '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:20px;border-top:1px solid #e4e4e7"><tr>'
				. '<td style="vertical-align:top;padding-top:8px">' . $detailsTable . '</td>'
				. '<td style="width:176px;vertical-align:top;padding:16px 0 0 16px">{{qr}}<div style="margin-top:6px;font-size:11px;color:#71717a;text-align:center;width:160px;' . $font . '">QR platba</div></td>'
				. '</tr></table>'
			: '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:20px;border-top:1px solid #e4e4e7">§ROWS§</table>';
		$detailRows = '';
		foreach ($details as [$label, $value]) {
			$detailRows .= '<tr>'
				. '<td style="padding:6px 0;color:#71717a;font-size:14px;' . $font . 'width:40%">' . $label . '</td>'
				. '<td style="padding:6px 0;font-size:14px;color:#18181b;' . $font . '">' . $value . '</td>'
				. '</tr>';
		}
		$detailsBlock = str_replace('§ROWS§', $detailRows, $detailsBlock);
		$itemsBlock = $items
			? '<div style="margin:24px 0 8px;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#71717a;' . $font . '">Položky</div>{{items}}'
			: '';

		return <<<HTML
			<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f4f5;{$font}color:#18181b">
			<tr><td align="center" style="padding:24px 12px">
			<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px">
			<tr>
				<td style="background:{$accent};border-radius:12px 12px 0 0;padding:20px 28px">
					<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>
						<td style="width:44px;vertical-align:middle"><div style="width:40px;height:40px;line-height:40px;border-radius:20px;background:rgba(255,255,255,.2);color:#ffffff;font-size:20px;text-align:center;{$font}">{$badge}</div></td>
						<td style="vertical-align:middle;padding-left:12px;{$font}">
							<div style="font-size:12px;color:rgba(255,255,255,.8)">{{supplier.name}}</div>
							<div style="font-size:18px;font-weight:bold;color:#ffffff">{$title}</div>
						</td>
					</tr></table>
				</td>
			</tr>
			<tr>
				<td style="padding:28px 28px 8px;{$font}">
					<p style="margin:0 0 20px;font-size:15px;line-height:1.55">{$lead}</p>
					<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:{$accentLight};border-radius:10px"><tr>{$highlightCells}</tr></table>
					{$detailsBlock}
					{$itemsBlock}
					<p style="margin:24px 0 20px;font-size:15px;line-height:1.55">{$closing}</p>
				</td>
			</tr>
			<tr>
				<td style="background:#fafafa;border-top:1px solid #e4e4e7;border-radius:0 0 12px 12px;padding:16px 28px;font-size:12px;line-height:1.6;color:#71717a;{$font}">
					<strong style="color:#3f3f46">{{supplier.name}}</strong><br>
					{{supplier.email}} · {{supplier.phone}} · {{supplier.web}}
				</td>
			</tr>
			</table>
			</td></tr>
			</table>
			HTML;
	}
}
