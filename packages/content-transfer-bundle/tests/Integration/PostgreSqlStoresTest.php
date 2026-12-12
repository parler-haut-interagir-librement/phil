<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Integration;

use Override;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap;
use Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalIdentityMap::class)]
#[CoversClass(DbalReceiptStore::class)]
#[CoversClass(ContentTransferTables::class)]
#[Group('postgresql')]
final class PostgreSqlStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
