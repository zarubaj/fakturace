<?php

declare(strict_types=1);

namespace App\Model\File;


/** Soubory na disku (var/storage). Nic se nemaže – zdrojem pravdy je DB (PDF lze vygenerovat znovu). */
interface FileStorage
{
	public function write(string $path, string $content): void;


	public function read(string $path): ?string;


	public function exists(string $path): bool;


	/** smaže soubor (neexistující tiše přeskočí) */
	public function delete(string $path): void;
}
