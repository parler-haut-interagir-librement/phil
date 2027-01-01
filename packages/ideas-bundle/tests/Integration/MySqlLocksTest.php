<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Integration;

use Override;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lock of an idea on MySQL 8.4 or MariaDB, under REPEATABLE READ.
 */
#[CoversClass(DoctrineIdeaRepository::class)]
#[Group('mysql')]
final class MySqlLocksTest extends ServerLocksTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    #[Override]
    protected function waitOneSecond(): string
    {
        return 'SET innodb_lock_wait_timeout = 1';
    }

    #[Override]
    protected function timeout(): string
    {
        return 'Lock wait timeout';
    }
}
