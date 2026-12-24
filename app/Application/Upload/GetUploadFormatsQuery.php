<?php

declare(strict_types=1);

namespace App\Application\Upload;

use App\Application\Shared\TenantContext;


/** Formáty nahrávaných souborů, které server přijme (REST/MCP get_upload_formats; web je ukazuje ve formulářích). */
final class GetUploadFormatsQuery
{
	public function __construct(
		private readonly UploadFormats $formats,
	) {
	}


	public function handle(TenantContext $ctx): UploadFormatsDto
	{
		$ctx->requireAnyScope('expenses:read', 'expenses:write', 'settings:read', 'settings:write');
		return new UploadFormatsDto($this->formats->attachments(), $this->formats->logo());
	}
}
