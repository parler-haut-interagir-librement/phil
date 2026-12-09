<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Integration;

use Doctrine\DBAL\Connection;
use Override;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on a MySQL server, whose default collation is blind to case: identifiers keep theirs.
 */
#[CoversClass(DbalCuratedListsStore::class)]
#[Group('mysql')]
final class MySqlStoreTest extends ServerStoreTestCase
{
    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }

    #[Override]
    protected function waitOneSecondAtMost(Connection $connection): void
    {
        $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    }
}
