<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Model\File\StoredFile;


interface StoredFileRepository
{
	public function add(StoredFile $file): void;


	public function remove(StoredFile $file): void;
}
