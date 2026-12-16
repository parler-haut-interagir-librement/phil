<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Integration;

use Override;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the account
 * takes `utf8mb4_bin`.
 */
#[CoversClass(DbalAccountTimeZoneStore::class)]
#[CoversClass(TimezoneDisplayTables::class)]
#[Group('mysql')]
final class MySqlStoresTest extends ServerStoresTestCase
{
    public function testTheAccountIsBinaryOnTheServer(): void
    {
        self::assertSame(
            ['account'],
            $this->connection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' ORDER BY COLUMN_NAME",
                [TimezoneDisplayTables::ACCOUNTS],
            ),
        );
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
