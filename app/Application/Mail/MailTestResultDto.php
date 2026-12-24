<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;


final readonly class MailTestResultDto extends Dto
{
	public function __construct(
		public bool $ok,
		public string $to,
		public ?string $error,
	) {
	}
}
