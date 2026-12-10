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
 * The store on PostgreSQL, read from `PHIL_TEST_POSTGRESQL_URL`, where a refused save would abort the application's
 * transaction without its savepoint.
 */
#[CoversClass(DbalEasyReadStore::class)]
#[CoversClass(EasyReadTables::class)]
#[CoversClass(ValidationConflict::class)]
#[Group('postgresql')]
final class PostgreSqlEasyReadStoreTest extends ServerStoreTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
