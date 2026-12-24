<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\League;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\AccessTokenTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;


/** JWT RS256; sub = „<userId>:<accountId>“ (token vázaný na uživatele a účet), u client_credentials „client:<accountId>“. */
final class AccessTokenEntity implements AccessTokenEntityInterface
{
	use AccessTokenTrait;
	use EntityTrait;
	use TokenEntityTrait;
}
