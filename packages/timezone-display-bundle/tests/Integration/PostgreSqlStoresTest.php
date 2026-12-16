<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Integration;

use Override;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`: a native boolean, and a refused `INSERT` that must
 * not abort the application's transaction.
 */
#[CoversClass(DbalAccountTimeZoneStore::class)]
#[CoversClass(TimezoneDisplayTables::class)]
#[Group('postgresql')]
final class PostgreSqlStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
