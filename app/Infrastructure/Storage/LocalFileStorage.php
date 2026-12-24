<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Model\File\FileStorage;
use Nette\Utils\FileSystem;


/** Soubory ve var/storage – zápis atomicky přes dočasný soubor; nic se nemaže. */
final class LocalFileStorage implements FileStorage
{
	public function __construct(
		private readonly string $baseDir,
	) {
	}


	public function write(string $path, string $content): void
	{
		$target = $this->resolve($path);
		FileSystem::createDir(dirname($target));
		$tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
		FileSystem::write($tmp, $content, null);
		FileSystem::rename($tmp, $target);
	}


	public function read(string $path): ?string
	{
		$file = $this->resolve($path);
		return is_file($file) ? FileSystem::read($file) : null;
	}


	public function exists(string $path): bool
	{
		return is_file($this->resolve($path));
	}


	public function delete(string $path): void
	{
		$file = $this->resolve($path);
		if (is_file($file)) {
			FileSystem::delete($file);
		}
	}


	private function resolve(string $path): string
	{
		if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
			throw new \InvalidArgumentException("Neplatná cesta v úložišti: '$path'.");
		}
		return $this->baseDir . '/' . $path;
	}
}
