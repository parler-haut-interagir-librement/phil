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
 * The tables on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the
 * identifiers take `utf8mb4_0900_bin`, which does not pad, or `utf8mb4_nopad_bin` on MariaDB.
 */
#[CoversClass(DbalIdentityMap::class)]
#[CoversClass(DbalReceiptStore::class)]
#[CoversClass(ContentTransferTables::class)]
#[Group('mysql')]
final class MySqlStoresTest extends ServerStoresTestCase
{
    public function testTheIdentifiersAreBinaryAndThePackageLongOnTheServer(): void
    {
        self::assertSame(
            ['id', 'kind', 'origin', 'origin', 'sha256', 'source', 'source_id', 'target_id'],
            $this->connection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?) AND COLLATION_NAME IN ('utf8mb4_0900_bin', 'utf8mb4_nopad_bin') ORDER BY COLUMN_NAME",
                [ContentTransferTables::IDENTITIES, ContentTransferTables::RECEIPTS],
            ),
        );
        self::assertSame('longtext', $this->connection()->fetchOne(
            "SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'package'",
            [ContentTransferTables::RECEIPTS],
        ));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
