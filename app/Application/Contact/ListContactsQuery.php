<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\Paginated;
use App\Application\Shared\TenantContext;
use App\Model\Contact\ContactRepository;


/** Kontakty účtu (sdílené všemi firmami). */
final class ListContactsQuery
{
	public function __construct(
		private readonly ContactRepository $contacts,
	) {
	}


	/**
	 * @param array<mixed> $filter query, active, page, limit
	 * @return Paginated<ContactDto>
	 */
	public function handle(TenantContext $ctx, array $filter = []): Paginated
	{
		$ctx->requireScope('contacts:read');
		$f = InputValidator::validate(ContactInputs::filter(), $filter);
		$page = (int) ($f['page'] ?? 1);
		$limit = (int) ($f['limit'] ?? 25);
		$result = $this->contacts->list(
			$ctx->accountId,
			CompanyMapper::strOrNull($f['query'] ?? null),
			isset($f['active']) ? (bool) $f['active'] : null,
			$page,
			$limit,
		);
		return new Paginated(array_map(ContactDto::from(...), $result['items']), $result['total'], $page, $limit);
	}


	public function get(TenantContext $ctx, int $id): ContactDto
	{
		$ctx->requireScope('contacts:read');
		return ContactDto::from($this->contacts->get($ctx->accountId, $id));
	}


	/** @return list<ContactDto> všechny aktivní kontakty (výběr odběratele v editoru) */
	public function allActive(TenantContext $ctx): array
	{
		$ctx->requireScope('contacts:read');
		return array_map(ContactDto::from(...), $this->contacts->list($ctx->accountId, null, true, 1, 10000)['items']);
	}
}
