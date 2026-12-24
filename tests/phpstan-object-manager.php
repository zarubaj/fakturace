<?php

declare(strict_types=1);

// EntityManager pro phpstan-doctrine (mapování entit, typy sloupců)
require __DIR__ . '/../vendor/autoload.php';

return App\Bootstrap::boot()->createContainer()->getByType(Doctrine\ORM\EntityManagerInterface::class);
