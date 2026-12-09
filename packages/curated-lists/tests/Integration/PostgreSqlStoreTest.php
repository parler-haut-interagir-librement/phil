<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Integration;

use Doctrine\DBAL\Connection;
use Override;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on a PostgreSQL server.
 */
#[CoversClass(DbalCuratedListsStore::class)]
#[Group('postgresql')]
final class PostgreSqlStoreTest extends ServerStoreTestCase
{
    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_POSTGRESQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }

    #[Override]
    protected function waitOneSecondAtMost(Connection $connection): void
    {
        $connection->executeStatement("SET lock_timeout = '1s'");
    }
}
