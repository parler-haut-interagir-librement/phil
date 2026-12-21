<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine\DbalStoresTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Both stores on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalDelegationStore::class)]
#[CoversClass(DbalActingStore::class)]
final class MySqlStoresTest extends DbalStoresTestCase
{
    #[Override]
    protected function connect(): Connection
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Set PHIL_TEST_MYSQL_URL to run this test against a real server.');
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
