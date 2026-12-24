<?php

declare(strict_types=1);

namespace App\Presentation\Dashboard;

use App\Application\Invoice\DashboardQuery;
use App\Application\Mail\ProformaInvoiceMailService;
use App\Model\Shared\DomainError;
use App\Presentation\UI\SecuredPresenter;


final class DashboardPresenter extends SecuredPresenter
{
	public function __construct(
		private readonly DashboardQuery $dashboard,
		private readonly ProformaInvoiceMailService $proformaMailer,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$this->template->stats = $this->dashboard->handle($this->tenant());
	}


	/** hromadné odeslání faktur z uhrazených výzev, které automat neodeslal (limit, chyba SMTP) */
	public function handleSendPendingInvoices(): void
	{
		try {
			$sent = $this->proformaMailer->sendPending($this->tenant());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.dashboard.pending_sent', $sent > 0 ? 'success' : 'warning', ['count' => $sent]);
		$this->redirect('this');
	}
}
