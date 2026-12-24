<?php

declare(strict_types=1);

namespace App\Presentation\Https;

use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Http\IRequest;
use Nette\Http\IResponse;


/**
 * Cíl Router\HttpsRouter: požadavek po HTTP → 308 na stejnou adresu přes https:// (metoda i tělo zůstávají);
 * akce misdirected (cizí doména v hlavičce Host) → 421.
 */
final class HttpsPresenter implements IPresenter
{
	public function __construct(
		private readonly IRequest $httpRequest,
		private readonly ?IResponse $httpResponse = null,
	) {
	}


	public function run(Request $request): Response
	{
		if ($request->getParameter('action') === 'misdirected') {
			$this->httpResponse?->setCode(IResponse::S421_MisdirectedRequest);
			return new TextResponse('Misdirected Request');
		}
		$url = $this->httpRequest->getUrl();
		$target = $url->withScheme('https')->withPort($url->getPort() === 80 ? 443 : (int) $url->getPort());
		return new RedirectResponse($target->getAbsoluteUrl(), IResponse::S308_PermanentRedirect);
	}
}
