<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\Account;
use App\Model\Account\AccountRepository;
use App\Model\Account\AccountUser;
use App\Model\Account\User;
use App\Model\Audit\AuditChannel;
use App\Model\Company\Company;
use App\Model\Company\CompanyData;
use App\Model\Company\CompanyDefaults;
use App\Model\Company\CompanyRepository;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\DomainError;


/**
 * Registrace: účet + první uživatel + první firma (s výchozími číselníky) v jedné transakci. Veřejná registrace
 * předává IP klienta – rate limit RegistrationThrottle; seed a konzole bez IP.
 */
final class RegisterAccountHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly PasswordHasher $hasher,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly RegistrationThrottle $throttle,
	) {
	}


	/**
	 * @param array<mixed> $input AccountInputs::registration()
	 * @return array{userId: int, accountId: int, companyId: int}
	 * @throws ValidationFailed | DomainError auth.registration_throttled
	 */
	public function handle(array $input, AuditChannel $channel = AuditChannel::Web, ?string $ip = null): array
	{
		if ($ip !== null && $this->throttle->isBlocked($ip)) {
			throw new DomainError('auth.registration_throttled');
		}
		$v = InputValidator::validate(AccountInputs::registration(), $input);
		$password = CompanyMapper::str($v['password']);
		if (mb_strlen($password) < AccountInputs::MinPasswordLength) {
			throw ValidationFailed::field('password', 'password.too_short', ['min' => AccountInputs::MinPasswordLength]);
		}
		/** @var array<string, mixed> $companyInput */
		$companyInput = $v['company'];
		$companyData = CompanyMapper::companyData($companyInput);

		try {
			$result = $this->transaction->run(fn(): array => $this->create($v, $password, $companyData, $channel));
		} catch (ValidationFailed $e) {
			// i obsazený e-mail se počítá do limitu – jinak by šlo z jedné IP bez omezení zjišťovat registrované adresy
			if ($ip !== null && in_array('email', array_column($e->errors, 'field'), true)) {
				$this->throttle->record($ip);
			}
			throw $e;
		}
		if ($ip !== null) {
			$this->throttle->record($ip);
		}
		return $result;
	}


	/**
	 * @param array<string, mixed> $v
	 * @return array{userId: int, accountId: int, companyId: int}
	 */
	private function create(array $v, string $password, CompanyData $companyData, AuditChannel $channel): array
	{
		$email = CompanyMapper::str($v['email']);
		if ($this->accounts->findUserByEmail($email) !== null) {
			throw ValidationFailed::field('email', 'user.email_taken');
		}
		$account = new Account($companyData->name);
		$user = new User($email, CompanyMapper::str($v['name']), $this->hasher->hash($password));
		$this->accounts->add($account);
		$this->accounts->add($user);
		$this->accounts->add(new AccountUser($account, $user));

		$company = new Company($account, $companyData->name, $companyData->legalForm, $companyData->ico, $companyData->address);
		$company->update($companyData);
		$this->companies->add($company);
		foreach (CompanyDefaults::create($company) as $entity) {
			$entity instanceof NumberSeries ? $this->series->add($entity) : $this->companies->add($entity);
		}
		$this->transaction->flush();

		$ctx = new TenantContext($account->getId(), $user->getId(), $company->getId(), $channel);
		$this->audit->record($ctx, 'account.registered', 'account', $account->getId(), ['email' => $user->getEmail()]);
		return ['userId' => $user->getId(), 'accountId' => $account->getId(), 'companyId' => $company->getId()];
	}
}
