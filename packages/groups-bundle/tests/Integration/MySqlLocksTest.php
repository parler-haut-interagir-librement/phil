<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Integration;

use Override;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The lock of a group on MySQL 8.4 or MariaDB, under REPEATABLE READ.
 */
#[CoversClass(DoctrineGroupRepository::class)]
#[CoversClass(Groups::class)]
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
