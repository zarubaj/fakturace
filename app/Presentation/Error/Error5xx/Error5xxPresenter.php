<?php

declare(strict_types=1);

namespace App\Presentation\Error\Error5xx;

use Nette;
use Nette\Application\Attributes\Requires;
use Nette\Application\Responses;
use Nette\Http;
use Tracy\ILogger;


/** Chyba serveru: zaloguje a vrátí statickou stránku (bez šablon a translátoru – mohou být příčinou chyby). */
#[Requires(forward: true)]
final class Error5xxPresenter implements Nette\Application\IPresenter
{
	public function __construct(
		private readonly ILogger $logger,
	) {
	}


	public function run(Nette\Application\Request $request): Nette\Application\Response
	{
		$exception = $request->getParameter('exception');
		if ($exception instanceof \Throwable) {
			$this->logger->log($exception, ILogger::EXCEPTION);
		}
		return new Responses\CallbackResponse(function (Http\IRequest $httpRequest, Http\IResponse $httpResponse): void {
			if (preg_match('#^text/html(?:;|$)#', (string) $httpResponse->getHeader('Content-Type'))) {
				require __DIR__ . '/500.phtml';
			}
		});
	}
}
