<?php

declare(strict_types=1);

namespace App\Infrastructure\Qr;

use App\Application\Pdf\QrPaymentImage;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;


/** QR kód (endroid/qr-code, error correction M): PNG pro mPDF, SVG pro web. */
final class EndroidQrPaymentImage implements QrPaymentImage
{
	public function png(string $payload, int $size = 300): string
	{
		return new PngWriter()->write($this->code($payload, $size))->getString();
	}


	public function svg(string $payload, int $size = 200): string
	{
		// vkládá se přímo do HTML – bez XML deklarace
		return new SvgWriter()->write($this->code($payload, $size), options: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true])->getString();
	}


	private function code(string $payload, int $size): QrCode
	{
		return new QrCode(
			data: $payload,
			encoding: new Encoding('UTF-8'),
			errorCorrectionLevel: ErrorCorrectionLevel::Medium,
			size: $size,
			margin: 0,
		);
	}
}
