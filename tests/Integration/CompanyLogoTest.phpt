<?php

/**
 * Logo firmy: nahrání (PNG/JPG podle obsahu, limity), náhled konceptu s logem, snapshot loga na vystaveném dokladu
 * (nové logo ani odebrání ho nemění, PDF se kreslí s logem z vystavení), REST upload / stažení / odebrání.
 */

declare(strict_types=1);

use App\Application\Company\CompanyLogoHandler;
use App\Application\Company\GetCompanySettingsQuery;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Jana Logová');
$logo = $s->get(CompanyLogoHandler::class);
$png = static function (int $width, int $height, int $red): string {
	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, 80, 40));
	ob_start();
	imagepng($image);
	return (string) ob_get_clean();
};
$images = static fn(string $pdf): int => substr_count($pdf, '/Subtype /Image');
$document = static fn(int $id) => $s->get(DocumentRepository::class)->get($ctx->companyId(), $id);

// bez loga: PDF konceptu má jen QR platbu
$draft = $s->draft($ctx);
$withoutLogo = $images($s->get(GetInvoicePdfQuery::class)->handle($ctx, $draft->id)->content);
Assert::false($s->get(GetCompanySettingsQuery::class)->handle($ctx)->hasLogo);
Assert::exception(fn() => $logo->download($ctx), NotFound::class);

// neplatné soubory
Assert::exception(fn() => $logo->uploadContent($ctx, 'logo.png', ''), DomainError::class, 'company.logo_empty');
$e = Assert::exception(fn() => $logo->uploadContent($ctx, 'logo.gif', 'GIF89a...'), DomainError::class, 'company.logo_invalid_type');
Assert::match('PNG, JPG%A?%', $e->params['formats']);
Assert::exception(fn() => $logo->uploadContent($ctx, 'logo.png', "\x89PNG\r\n\x1A\n" . str_repeat('x', 100)), DomainError::class, 'company.logo_invalid_image');
Assert::exception(fn() => $logo->uploadContent($ctx, 'logo.png', "\x89PNG\r\n\x1A\n" . str_repeat('x', CompanyLogoHandler::MaxBytes)), DomainError::class, 'company.logo_too_large');

// nahrání (base64 jako REST/MCP) → koncept se kreslí s aktuálním logem
$first = $png(300, 100, 200);
Assert::true($logo->upload($ctx, ['filename' => 'logo.png', 'content' => base64_encode($first)])->hasLogo);
Assert::same(['logo.png', 'image/png', $first], [$logo->download($ctx)->filename, $logo->download($ctx)->mimeType, $logo->download($ctx)->content]);
Assert::true($images($s->get(GetInvoicePdfQuery::class)->handle($ctx, $draft->id)->content) > $withoutLogo);

// vystavení: snapshot loga; nové logo ani odebrání vystavený doklad nemění
$issued = $s->issued($ctx);
$firstFile = $document($issued->id)->getSupplierLogo();
Assert::notNull($firstFile);
Assert::same('logo', $firstFile->getKind()->value);
$withLogo = $images($s->get(GetInvoicePdfQuery::class)->handle($ctx, $issued->id)->content);
Assert::true($withLogo > $withoutLogo);
$logo->uploadContent($ctx, 'nove.png', $png(200, 200, 20));
$logo->remove($ctx);
Assert::false($s->get(GetCompanySettingsQuery::class)->handle($ctx)->hasLogo);
Assert::same($firstFile->getId(), $document($issued->id)->getSupplierLogo()?->getId());
// regenerace archivovaného PDF kreslí logo z vystavení
Assert::same($withLogo, $images($s->get(App\Application\Pdf\InvoicePdfService::class)->regenerate($document($issued->id))));
// po odebrání: nový doklad bez loga
$plain = $s->issued($ctx);
Assert::null($document($plain->id)->getSupplierLogo());
Assert::same($withoutLogo, $images($s->get(GetInvoicePdfQuery::class)->handle($ctx, $plain->id)->content));

// velikost: koncept podle firmy, vystavený doklad si nese svou i při regeneraci
$logo->uploadContent($ctx, 'logo.png', $png(1200, 400, 90));
$logoMm = static function (string $pdf): array {
	// rozměry prvního (největšího na šířku) obrázku loga 3 : 1 z matice „w 0 0 h x y cm“ v obsahu stránky
	preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdf, $streams);
	foreach ($streams[1] as $stream) {
		preg_match_all('~([\d.]+) 0 0 ([\d.]+) [\d.]+ [\d.]+ cm /I~', (string) @gzuncompress($stream), $m, PREG_SET_ORDER);
		foreach ($m as [, $width, $height]) {
			if (abs((float) $width / (float) $height - 3) < 0.05) {
				return [round((float) $width * 25.4 / 72), round((float) $height * 25.4 / 72)];
			}
		}
	}
	return [];
};
$pdfOf = static fn(int $id): string => $s->get(GetInvoicePdfQuery::class)->handle($ctx, $id)->content;
Assert::same('large', $s->get(GetCompanySettingsQuery::class)->handle($ctx)->logoSize);
Assert::same([60.0, 20.0], $logoMm($pdfOf($draft->id)));
$large = $s->issued($ctx);
Assert::same('small', $logo->resize($ctx, ['size' => 'small'])->logoSize);
Assert::same([30.0, 10.0], $logoMm($pdfOf($draft->id)));
$small = $s->issued($ctx);
$logo->resize($ctx, ['size' => 'medium']);
Assert::same([45.0, 15.0], $logoMm($pdfOf($draft->id)));
$pdfService = $s->get(App\Application\Pdf\InvoicePdfService::class);
Assert::same([60.0, 20.0], $logoMm($pdfService->regenerate($document($large->id))));
Assert::same([30.0, 10.0], $logoMm($pdfService->regenerate($document($small->id))));
Assert::exception(fn() => $logo->resize($ctx, ['size' => 'huge']), App\Application\Shared\ValidationFailed::class);

// REST: nahrání, stažení, odebrání; zápis jen se settings:write
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$token = $oauth->clientCredentialsToken($ctx);
$cid = $ctx->companyId();
$jpeg = (static function (): string {
	$image = imagecreatetruecolor(120, 40);
	ob_start();
	imagejpeg($image);
	return (string) ob_get_clean();
})();
$put = $http->rest('PUT', "/companies/$cid/settings/logo", $token, ['filename' => 'logo.jpg', 'content' => base64_encode($jpeg)]);
Assert::same(200, $put['status'], $put['body']);
Assert::true($put['json']['hasLogo']);
Assert::same('small', $http->rest('PUT', "/companies/$cid/settings/logo-size", $token, ['size' => 'small'])['json']['logoSize']);
$get = $http->rest('GET', "/companies/$cid/settings/logo", $token);
Assert::same([200, $jpeg], [$get['status'], $get['body']]);
Assert::same(422, $http->rest('PUT', "/companies/$cid/settings/logo", $token, ['filename' => 'x.png'])['status']);
Assert::same(403, $http->rest('PUT', "/companies/$cid/settings/logo", $oauth->clientCredentialsToken($ctx, ['settings:read']), ['filename' => 'logo.jpg', 'content' => base64_encode($jpeg)])['status']);
Assert::false($http->rest('DELETE', "/companies/$cid/settings/logo", $token)['json']['hasLogo']);
Assert::same(404, $http->rest('GET', "/companies/$cid/settings/logo", $token)['status']);
Assert::true(isset($http->rest('GET', '/openapi.json', null)['json']['paths']['/api/v1/companies/{companyId}/settings/logo']['put']));

// logo jako WebP / HEIC: umí-li to server, převede se na PNG (průhlednost zůstane); formáty vrací get_upload_formats
$formats = $http->rest('GET', '/upload-formats', $token);
Assert::same(200, $formats['status'], $formats['body']);
Assert::same(['image/png', 'image/jpeg'], array_slice(array_column($formats['json']['logo'], 'mime'), 0, 2));
Assert::same(['application/pdf', 'image/jpeg', 'image/png'], array_slice(array_column($formats['json']['attachments'], 'mime'), 0, 3));
Assert::same(403, $http->rest('GET', '/upload-formats', $oauth->clientCredentialsToken($ctx, ['invoices:read']))['status']);
if (in_array('image/webp', array_column($formats['json']['logo'], 'mime'), true)) {
	Assert::same('image/png', array_column($formats['json']['logo'], 'convertedTo', 'mime')['image/webp']);
	$webp = (static function (): string {
		$image = imagecreatetruecolor(200, 80);
		imagesavealpha($image, true);
		imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
		ob_start();
		imagewebp($image, null, 100);
		return (string) ob_get_clean();
	})();
	$logo->uploadContent($ctx, 'znacka.webp', $webp);
	$stored = $logo->download($ctx);
	Assert::same(['znacka.png', 'image/png'], [$stored->filename, $stored->mimeType]);
	Assert::same([200, 80], array_slice((array) getimagesizefromstring($stored->content), 0, 2));
}
if (in_array('image/heic', array_column($formats['json']['logo'], 'mime'), true)) {
	$logo->uploadContent($ctx, 'logo.HEIC', (string) file_get_contents(__DIR__ . '/../Fixtures/images/sample.heic'));
	Assert::same(['logo.png', 'image/png'], [$logo->download($ctx)->filename, $logo->download($ctx)->mimeType]);
}
