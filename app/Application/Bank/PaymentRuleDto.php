<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Payment\PaymentRule;


final readonly class PaymentRuleDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public int $priority,
		public string $direction,
		public ?int $bankAccountId,
		public ?string $counterpartyAccount,
		public ?string $counterpartyBankCode,
		public ?string $variableSymbol,
		public ?string $specificSymbol,
		public ?string $constantSymbol,
		public ?string $messageContains,
		public ?string $amountFrom,
		public ?string $amountTo,
		public int $categoryId,
		public string $categoryName,
		/** směr kategorie income | expense | both – pravidlo zařadí jen pohyby tohoto směru */
		public string $categoryDirection,
		public string $note,
		public bool $active,
		public int $appliedCount,
		public ?string $lastAppliedAt,
	) {
	}


	public static function from(PaymentRule $r): self
	{
		return new self(
			$r->getId(), $r->getName(), $r->getPriority(), $r->getDirection()->value, $r->getBankAccount()?->getId(),
			$r->getCounterpartyAccount(), $r->getCounterpartyBankCode(), $r->getVariableSymbol(), $r->getSpecificSymbol(),
			$r->getConstantSymbol(), $r->getMessageContains(), $r->getAmountFrom(), $r->getAmountTo(), $r->getCategory()->getId(),
			$r->getCategory()->getPath(), $r->getCategory()->getDirection()->value, $r->getNote(), $r->isActive(), $r->getAppliedCount(), Formats::dateTime($r->getLastAppliedAt()),
		);
	}
}
