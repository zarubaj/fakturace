<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;


/** Ukončí všechna přihlášení uživatele (sessionVersion) a zneplatní jeho OAuth tokeny (ne tokeny aplikací účtu). */
final class LogoutEverywhereHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly UserTokenRevocation $tokens,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx): void
	{
		$this->transaction->run(function () use ($ctx): void {
			$this->accounts->getUser((int) $ctx->userId)->logoutEverywhere();
			// i OAuth tokeny na uživatele: klient (AI agent) se musí znovu autorizovat, souhlas zůstává
			$this->tokens->revokeAll((int) $ctx->userId);
			$this->audit->record($ctx, 'user.logged_out_everywhere', 'user', $ctx->userId);
		});
	}
}
