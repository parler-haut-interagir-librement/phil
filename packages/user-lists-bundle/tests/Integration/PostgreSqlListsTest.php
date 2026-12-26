<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Integration;

use Override;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(ListPresence::class)]
#[CoversClass(UserListsPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlListsTest extends ServerListsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
