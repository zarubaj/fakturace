<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\League;

use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\Traits\AuthCodeTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;


final class AuthCodeEntity implements AuthCodeEntityInterface
{
	use EntityTrait;
	use TokenEntityTrait;
	use AuthCodeTrait;
}
