<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Integration;

use Override;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalLedgerTransaction;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The ledger on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalReputationStore::class)]
#[CoversClass(DbalLedgerTransaction::class)]
#[CoversClass(ReputationTables::class)]
#[Group('postgresql')]
final class PostgreSqlReputationStoreTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
