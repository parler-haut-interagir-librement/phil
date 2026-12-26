<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

#[CoversNothing]
#[Group('mariadb')]
final class MariaDbStoresTest extends ServerStoresTestCase
{
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }
}
