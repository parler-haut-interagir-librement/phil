<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Integration;

use Override;
use Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the
 * identifiers take `utf8mb4_bin`.
 */
#[CoversClass(DbalLodgingStore::class)]
#[CoversClass(LodgingTables::class)]
#[Group('mysql')]
final class MySqlLodgingStoreTest extends ServerLodgingStoreTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $connection = $this->connection();

        foreach ([
            LodgingTables::events(self::PREFIX) => ['id'],
            LodgingTables::stays(self::PREFIX) => ['event', 'guest'],
            LodgingTables::beds(self::PREFIX) => ['bed', 'event', 'guest', 'room'],
        ] as $table => $columns) {
            self::assertSame($columns, $connection->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
