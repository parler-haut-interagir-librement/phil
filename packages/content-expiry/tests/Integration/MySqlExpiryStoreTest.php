<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Integration;

use Override;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The records on MySQL or MariaDB, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalExpiryStore::class)]
#[Group('mysql')]
final class MySqlExpiryStoreTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
