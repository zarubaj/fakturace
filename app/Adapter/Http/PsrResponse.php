<?php

declare(strict_types=1);

namespace App\Adapter\Http;

use Nette\Application\Response;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Psr\Http\Message\ResponseInterface;


/** Odeslání PSR-7 odpovědi přes Nette. */
final class PsrResponse implements Response
{
	public function __construct(
		public readonly ResponseInterface $response,
	) {
	}


	public function send(IRequest $httpRequest, IResponse $httpResponse): void
	{
		$httpResponse->setCode($this->response->getStatusCode());
		foreach ($this->response->getHeaders() as $name => $values) {
			$httpResponse->setHeader((string) $name, implode(', ', $values));
		}
		$body = $this->response->getBody();
		if ($body->isSeekable()) {
			$body->rewind();
		}
		echo $body->getContents();
	}
}
