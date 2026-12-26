<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Integration;

use Override;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(ListPresence::class)]
#[CoversClass(UserListsPrivacy::class)]
#[Group('mysql')]
final class MySqlListsTest extends ServerListsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
