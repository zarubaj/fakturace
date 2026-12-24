<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

return new App\Tests\Toolkit\Scenario(App\Tests\Toolkit\TestContainer::create());
