<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\Microseconds;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Both stores on SQLite in memory.
 */
#[CoversClass(DbalDelegationStore::class)]
#[CoversClass(DbalActingStore::class)]
#[CoversClass(Microseconds::class)]
#[CoversClass(TableName::class)]
final class SqliteStoresTest extends DbalStoresTestCase
{
    #[Override]
    protected function connect(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }
}
