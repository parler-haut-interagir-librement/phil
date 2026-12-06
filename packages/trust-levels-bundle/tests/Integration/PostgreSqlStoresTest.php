<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Integration;

use Override;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Infrastructure\Privacy\TrustLevelsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The stores on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collation is deterministic: the
 * columns keep it and still tell the keys apart.
 */
#[CoversClass(DbalTrustStore::class)]
#[CoversClass(DbalPseudonymStore::class)]
#[CoversClass(TrustTables::class)]
#[CoversClass(TrustLevelsPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
