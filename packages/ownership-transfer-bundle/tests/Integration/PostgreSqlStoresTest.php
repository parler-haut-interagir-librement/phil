<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Integration;

use Override;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collation is deterministic: the
 * columns keep it and still tell the identifiers apart.
 */
#[CoversClass(DbalOwnershipTransferStore::class)]
#[CoversClass(OwnershipTransferTables::class)]
#[Group('postgresql')]
final class PostgreSqlStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
