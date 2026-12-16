<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Integration;

use Override;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the
 * identifiers take `utf8mb4_bin`.
 */
#[CoversClass(DbalOwnershipTransferStore::class)]
#[CoversClass(OwnershipTransferTables::class)]
#[Group('mysql')]
final class MySqlStoresTest extends ServerStoresTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        self::assertSame(
            ['from_member', 'id', 'kept_role', 'pending_resource', 'resource_id', 'resource_type', 'settled_by', 'status', 'to_member'],
            $this->connection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' ORDER BY COLUMN_NAME",
                [OwnershipTransferTables::TRANSFERS],
            ),
        );
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
