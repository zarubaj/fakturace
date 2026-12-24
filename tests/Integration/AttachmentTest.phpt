<?php

/**
 * Přílohy přijatého dokladu: typ podle obsahu, HEIC/WebP převedené na JPG (jen umí-li to server – jinak odmítnuté),
 * limity, hlavní příloha, stažení, smazání.
 */

declare(strict_types=1);

use App\Application\Expense\DeleteReceivedDocumentHandler;
use App\Application\Expense\DocumentAttachmentsHandler;
use App\Application\Expense\ListReceivedDocumentsQuery;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Upload\UploadFormats;
use App\Model\File\FileStorage;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 12:00:00');
$ctx = $s->newTenant();
$other = $s->newTenant('Jiná firma');
$handler = $s->get(DocumentAttachmentsHandler::class);
$storage = $s->get(FileStorage::class);
$pdf = (string) file_get_contents(__DIR__ . '/../Fixtures/attachments/faktura-dodavatele.pdf');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true);

// koncept jen se scanem (tok AI asistenta): bez položek a dodavatele, příloha v attachments
$draft = $s->get(SaveReceivedDocumentHandler::class)->handle($ctx, null, [
	'attachments' => [['filename' => 'scan.pdf', 'content' => base64_encode($pdf)]],
]);
Assert::same('draft', $draft->status);
Assert::count(1, $draft->attachments);
Assert::same('application/pdf', $draft->attachments[0]->mime);
Assert::true($draft->attachments[0]->isPrimary);
$file = $handler->download($ctx, $draft->id, $draft->attachments[0]->id);
Assert::same($pdf, $file->content);
Assert::same('scan.pdf', $file->filename);

// PNG podle obsahu (přípona se ignoruje); druhá příloha není hlavní, pak se jí stane
$doc = $handler->add($ctx, $draft->id, ['filename' => 'foto.pdf', 'content' => base64_encode((string) $png)]);
Assert::same(['application/pdf', 'image/png'], array_map(fn($a) => $a->mime, $doc->attachments));
$doc = $handler->setPrimary($ctx, $draft->id, $doc->attachments[1]->id);
Assert::same('image/png', $doc->attachments[0]->mime);
Assert::true($doc->attachments[0]->isPrimary);
Assert::same(2, $s->get(ListReceivedDocumentsQuery::class)->handle($ctx)->items[0]->attachmentCount);

// neplatný typ (chyba vyjmenuje formáty, které server přijme)
$e = Assert::exception(fn() => $handler->add($ctx, $draft->id, ['filename' => 'x.txt', 'content' => base64_encode('ahoj')]), DomainError::class, 'attachment.invalid_type');
$formats = $s->get(UploadFormats::class);
Assert::same(UploadFormats::labels($formats->attachments()), $e->params['formats']);
Assert::match('PDF, JPG, PNG%A?%', $e->params['formats']);

// fotka z iPhonu (HEIC): umí-li server převod (vývojový a produkční image ano), uloží se jako JPG, jinak se odmítne
$heic = (string) file_get_contents(__DIR__ . '/../Fixtures/images/sample.heic');
$supported = in_array(UploadFormats::Heic, array_map(fn($f) => $f->mime, $formats->attachments()), true);
if ($supported) {
	$withPhoto = $handler->add($ctx, $draft->id, ['filename' => 'IMG_0001.HEIC', 'content' => base64_encode($heic)]);
	$photo = $withPhoto->attachments[array_key_last($withPhoto->attachments)];
	Assert::same(['IMG_0001.jpg', 'image/jpeg'], [$photo->filename, $photo->mime]);
	$jpeg = $handler->download($ctx, $draft->id, $photo->id)->content;
	$size = getimagesizefromstring($jpeg) ?: [];
	Assert::same([64, 48, 'image/jpeg'], [$size[0] ?? null, $size[1] ?? null, $size['mime'] ?? null]);
	$path = $s->get(Doctrine\DBAL\Connection::class)->fetchOne('SELECT f.path FROM document_attachment a JOIN stored_file f ON f.id = a.file_id WHERE a.id = ?', [$photo->id]);
	Assert::match('%a%.jpg', (string) $path);
	$handler->remove($ctx, $draft->id, $photo->id);
	// poškozená fotka se správnou hlavičkou
	Assert::exception(fn() => $handler->add($ctx, $draft->id, ['filename' => 'IMG_0002.HEIC', 'content' => base64_encode(substr($heic, 0, 120))]), DomainError::class, 'attachment.invalid_image');
} else {
	Assert::exception(fn() => $handler->add($ctx, $draft->id, ['filename' => 'IMG_0001.HEIC', 'content' => base64_encode($heic)]), DomainError::class, 'attachment.heic_unsupported');
}
// WebP bez podpory serveru = format_unsupported s názvem formátu
if (!in_array(UploadFormats::Webp, array_map(fn($f) => $f->mime, $formats->attachments()), true)) {
	$e = Assert::exception(fn() => $handler->add($ctx, $draft->id, ['filename' => 'x.webp', 'content' => base64_encode("RIFF\x00\x00\x00\x00WEBPVP8 ")]), DomainError::class, 'attachment.format_unsupported');
	Assert::same('WebP', $e->params['format']);
}

// odebrání hlavní: hlavní se stane zbylá, soubor zmizí z úložiště
$removedPath = $s->get(Doctrine\DBAL\Connection::class)->fetchOne('SELECT f.path FROM document_attachment a JOIN stored_file f ON f.id = a.file_id WHERE a.id = ?', [$doc->attachments[0]->id]);
$doc = $handler->remove($ctx, $draft->id, $doc->attachments[0]->id);
Assert::count(1, $doc->attachments);
Assert::true($doc->attachments[0]->isPrimary);
Assert::false($storage->exists((string) $removedPath));

// limit 10 příloh
for ($i = 0; $i < 9; $i++) {
	$handler->add($ctx, $draft->id, ['filename' => "p$i.png", 'content' => base64_encode((string) $png)]);
}
Assert::exception(fn() => $handler->add($ctx, $draft->id, ['filename' => 'navic.png', 'content' => base64_encode((string) $png)]), DomainError::class, 'attachment.too_many');

// izolace tenantu
Assert::exception(fn() => $handler->download($other, $draft->id, $doc->attachments[0]->id), NotFound::class);

// smazání konceptu smaže i soubory
$path = $s->get(Doctrine\DBAL\Connection::class)->fetchOne('SELECT f.path FROM document_attachment a JOIN stored_file f ON f.id = a.file_id WHERE a.document_id = ? LIMIT 1', [$draft->id]);
Assert::true($storage->exists((string) $path));
$s->get(DeleteReceivedDocumentHandler::class)->handle($ctx, $draft->id);
Assert::false($storage->exists((string) $path));
Assert::same(0, (int) $s->get(Doctrine\DBAL\Connection::class)->fetchOne('SELECT COUNT(*) FROM stored_file WHERE kind = ? AND company_id = ?', ['attachment', $ctx->companyId()]));
