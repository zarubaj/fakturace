<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Company\PaymentMethod;


final class SavePaymentMethodHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): PaymentMethodDto
	{
		$ctx->requireScope('settings:write');
		$data = CompanyMapper::paymentMethodData(InputValidator::validate(CompanyInputs::paymentMethod(), $input));
		return $this->transaction->run(function () use ($ctx, $id, $data): PaymentMethodDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			if ($id === null) {
				$method = new PaymentMethod($company, $data);
				$this->companies->add($method);
			} else {
				$method = $this->companies->getPaymentMethod($company->getId(), $id);
				$method->update($data);
			}
			if ($data->isDefault) {
				foreach ($this->companies->listPaymentMethods($company->getId()) as $other) {
					if ($other !== $method) {
						$other->unsetDefault();
					}
				}
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'payment_method.created' : 'payment_method.updated', 'payment_method', $method->getId());
			return PaymentMethodDto::from($method);
		});
	}
}
