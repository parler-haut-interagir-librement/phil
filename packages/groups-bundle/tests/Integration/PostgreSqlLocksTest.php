<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Integration;

use Override;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lock of a group on PostgreSQL 17, under READ COMMITTED.
 */
#[CoversClass(DoctrineGroupRepository::class)]
#[CoversClass(Groups::class)]
#[Group('postgresql')]
final class PostgreSqlLocksTest extends ServerLocksTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    #[Override]
    protected function waitOneSecond(): string
    {
        return "SET lock_timeout = '1s'";
    }

    #[Override]
    protected function timeout(): string
    {
        return 'lock timeout';
    }
}
