<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Integration;

use Override;
use Phil\EasyReadBundle\Application\Exception\ValidationConflict;
use Phil\EasyReadBundle\Infrastructure\Doctrine\DbalEasyReadStore;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the
 * identifiers take `utf8mb4_bin`, and the body a MEDIUMTEXT.
 */
#[CoversClass(DbalEasyReadStore::class)]
#[CoversClass(EasyReadTables::class)]
#[CoversClass(ValidationConflict::class)]
#[Group('mysql')]
final class MySqlEasyReadStoreTest extends ServerStoreTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $connection = $this->connection();

        foreach ([
            EasyReadTables::versions(self::PREFIX) => ['author', 'content_id', 'content_type', 'revised_by', 'source_fingerprint', 'withdrawn_by'],
            EasyReadTables::reviews(self::PREFIX) => ['reviewer'],
        ] as $table => $columns) {
            self::assertSame($columns, $connection->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }

        self::assertSame('mediumtext', $connection->fetchOne(
            "SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'body'",
            [EasyReadTables::versions(self::PREFIX)],
        ));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
