<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Integration;

use Override;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lock of an idea on PostgreSQL 17, under READ COMMITTED.
 */
#[CoversClass(DoctrineIdeaRepository::class)]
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
