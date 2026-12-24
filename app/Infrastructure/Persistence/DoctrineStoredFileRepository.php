<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Pdf\StoredFileRepository;
use App\Model\File\StoredFile;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineStoredFileRepository implements StoredFileRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function remove(StoredFile $file): void
	{
		$this->em->remove($file);
	}


	public function add(StoredFile $file): void
	{
		$this->em->persist($file);
	}
}
