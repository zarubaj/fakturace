<?php

declare(strict_types=1);

namespace App\Presentation\Error\Error4xx;

use App\Presentation\UI\BasePresenter;
use Nette\Application\Attributes\Requires;
use Nette\Application\BadRequestException;


#[Requires(methods: '*', forward: true)]
final class Error4xxPresenter extends BasePresenter
{
	public function renderDefault(BadRequestException $exception): void
	{
		$code = $exception->getCode();
		$this->getHttpResponse()->setCode($code);
		$this->template->code = $code;
		$this->template->key = in_array($code, [403, 404, 405, 410], true) ? (string) $code : '4xx';
	}
}
