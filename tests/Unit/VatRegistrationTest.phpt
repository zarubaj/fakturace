<?php

/**
 * Registrace k DPH jako intervaly: stav k datu včetně hraničních dnů a mezer,
 * budoucí registrace, překryv odmítnut, trvající dřívější interval se novým ukončí (IO → plátce), konec a obnovení,
 * synchronizace DIČ firmy, validace intervalu.
 */

declare(strict_types=1);

use App\Model\Company\TaxPeriod;
use App\Model\Company\VatRegistrationData;
use App\Model\Company\VatStatus;
use App\Model\Shared\DomainError;
use App\Tests\Unit\Helpers;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$d = static fn(string $date): DateTimeImmutable => new DateTimeImmutable($date);
$data = static fn(string $from, ?string $to = null, VatStatus $status = VatStatus::Payer, string $dic = 'CZ8001011234', ?TaxPeriod $period = TaxPeriod::Month) =>
	new VatRegistrationData($status, $d($from), $to === null ? null : $d($to), $dic, $status === VatStatus::Payer ? $period : null);
$today = $d('2026-03-01');

$company = Helpers::company();
Assert::same(VatStatus::None, $company->vatStatusAt($today));
Assert::null($company->getDic());

// budoucí registrace plátce od 1. 1. 2027 (rozhodnutí FÚ zapsané předem) – do té doby neplátce
[$payer, $ended] = $company->addVatRegistration($data('2027-01-01'), null, $today);
Assert::same([], $ended);
Assert::same(VatStatus::None, $company->vatStatusAt($d('2026-12-31')));
Assert::same(VatStatus::Payer, $company->vatStatusAt($d('2027-01-01')));
Assert::same(VatStatus::Payer, $company->vatStatusAt($d('2030-06-30 15:30')));
Assert::same('CZ8001011234', $company->getDic()); // firma bez DIČ dostane DIČ registrace

// zrušení k 30. 6. 2027 a znovu od 1. 1. 2028 – mezera = neplátce
$company->endVatRegistration($payer, $d('2027-06-30'), $today);
Assert::same(VatStatus::Payer, $company->vatStatusAt($d('2027-06-30')));
Assert::same(VatStatus::None, $company->vatStatusAt($d('2027-07-01')));
[$again] = $company->addVatRegistration($data('2028-01-01', period: TaxPeriod::Quarter), null, $today);
Assert::same(VatStatus::None, $company->vatStatusAt($d('2027-12-31')));
Assert::same(TaxPeriod::Quarter, $company->vatRegistrationAt($d('2028-02-01'))?->getTaxPeriod());

// překryv s ukončeným intervalem nejde (ani identifikovaná osoba), na hraně o den taky ne
Assert::exception(static fn() => $company->addVatRegistration($data('2027-06-30', '2027-08-31', VatStatus::Identified), null, $today), DomainError::class, 'vat_registration.overlap');
// mezera mezi intervaly jde vyplnit identifikovanou osobou
$company->addVatRegistration($data('2027-07-01', '2027-12-31', VatStatus::Identified), null, $today);
Assert::same(VatStatus::Identified, $company->vatStatusAt($d('2027-07-01')));
Assert::same(VatStatus::Identified, $company->vatStatusAt($d('2027-12-31')));
Assert::count(3, $company->getVatRegistrations());
Assert::same(['2027-01-01', '2027-07-01', '2028-01-01'], array_map(static fn($r) => $r->getValidFrom()->format('Y-m-d'), $company->getVatRegistrations()));

// prodloužení konce přes další interval = překryv
Assert::exception(static fn() => $company->endVatRegistration($payer, $d('2027-07-15'), $today), DomainError::class, 'vat_registration.overlap');
Assert::exception(static fn() => $company->endVatRegistration($payer, null, $today), DomainError::class, 'vat_registration.overlap');
Assert::exception(static fn() => $company->endVatRegistration($payer, $d('2026-12-31'), $today), DomainError::class, 'vat_registration.valid_to_before_from');

// identifikovaná osoba → plátce: trvající IO se ukončí dnem před registrací plátce
$io = Helpers::company(2);
[$identified] = $io->addVatRegistration($data('2025-05-01', status: VatStatus::Identified, dic: 'CZ12345679'), null, $today);
Assert::same(VatStatus::Identified, $io->vatStatusAt($today));
Assert::same('CZ12345679', $io->getDic());
[, $ended] = $io->addVatRegistration($data('2026-04-01', dic: 'CZ12345679'), null, $today);
Assert::same([$identified], $ended);
Assert::same('2026-03-31', $identified->getValidTo()?->format('Y-m-d'));
Assert::same(VatStatus::Identified, $io->vatStatusAt($d('2026-03-31')));
Assert::same(VatStatus::Payer, $io->vatStatusAt($d('2026-04-01')));
// ohraničený interval uvnitř trvajícího ho neukončí – překryv
Assert::exception(static fn() => $io->addVatRegistration($data('2026-06-01', '2026-06-30', VatStatus::Identified), null, $today), DomainError::class, 'vat_registration.overlap');
// nový interval, který začíná dřív než trvající, ten neukončí – překryv
Assert::exception(static fn() => $io->addVatRegistration($data('2026-01-01', '2026-02-01'), null, $today), DomainError::class, 'vat_registration.overlap');

// úprava a odstranění, DIČ firmy podle registrace platné dnes
$io->updateVatRegistration($identified, $data('2025-05-01', '2026-03-31', VatStatus::Identified, 'CZ8001011234'), $today);
Assert::same('CZ8001011234', $io->getDic());
$io->removeVatRegistration($identified, $today);
Assert::same(VatStatus::None, $io->vatStatusAt($d('2025-06-01')));

// validace
$v = Helpers::company(3);
Assert::exception(static fn() => $v->addVatRegistration($data('2026-01-01', dic: '12345678'), null, $today), DomainError::class, 'vat_registration.dic_invalid');
Assert::exception(static fn() => $v->addVatRegistration($data('2026-01-01', dic: 'SK1234567890'), null, $today), DomainError::class, 'vat_registration.dic_invalid');
Assert::exception(static fn() => $v->addVatRegistration($data('2026-02-01', '2026-01-31'), null, $today), DomainError::class, 'vat_registration.valid_to_before_from');
Assert::exception(static fn() => $v->addVatRegistration($data('2026-01-01', period: null), null, $today), DomainError::class, 'vat_registration.tax_period_required');
Assert::exception(static fn() => $v->addVatRegistration($data('2026-01-01', status: VatStatus::None), null, $today), LogicException::class);
[$spaced] = $v->addVatRegistration($data('2026-01-01', dic: 'cz 8001 011 234'), null, $today);
Assert::same('CZ8001011234', $spaced->getDic());
Assert::null($v->addVatRegistration($data('2026-06-01', status: VatStatus::Identified), null, $today)[0]->getTaxPeriod());
Assert::same(VatStatus::Payer, $v->vatStatusAt($d('2026-05-31')));

// povinnost registrace IO: neplátce fakturuje odběrateli s DIČ z jiného státu EU
Assert::true(App\Model\Document\VatMode::requiresIdentification(VatStatus::None, 'de', 'DE123456789'));
Assert::false(App\Model\Document\VatMode::requiresIdentification(VatStatus::None, 'DE', null)); // spotřebitel
Assert::false(App\Model\Document\VatMode::requiresIdentification(VatStatus::None, 'CZ', 'CZ12345679'));
Assert::false(App\Model\Document\VatMode::requiresIdentification(VatStatus::None, 'US', 'US123'));
Assert::false(App\Model\Document\VatMode::requiresIdentification(VatStatus::Identified, 'DE', 'DE123456789'));
