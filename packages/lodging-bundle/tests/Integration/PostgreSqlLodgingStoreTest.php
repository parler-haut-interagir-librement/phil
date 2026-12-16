<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Integration;

use Override;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, which aborts a transaction on a refused statement:
 * the save that finds its row inserts in a save point.
 */
#[CoversClass(DbalLodgingStore::class)]
#[CoversClass(LodgingTables::class)]
#[Group('postgresql')]
final class PostgreSqlLodgingStoreTest extends ServerLodgingStoreTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
