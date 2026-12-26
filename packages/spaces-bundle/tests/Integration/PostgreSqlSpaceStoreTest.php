<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Integration;

use Override;
use Phil\SpacesBundle\Domain\Model\StoredSpace;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineSpaceStore::class)]
#[CoversClass(StoredSpace::class)]
#[Group('postgresql')]
final class PostgreSqlSpaceStoreTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
