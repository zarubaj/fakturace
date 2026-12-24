<?php

declare(strict_types=1);

namespace App\Model\Audit;


enum AuditChannel: string
{
	case Web = 'web';
	case Api = 'api';
	case Mcp = 'mcp';
	case Cli = 'cli';
}
