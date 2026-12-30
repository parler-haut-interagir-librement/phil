<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Integration;

use Override;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The former texts on MySQL 8.4 or MariaDB 11.8, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineForumRepository::class)]
#[Group('mysql')]
final class MySqlHistoryTest extends ServerHistoryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
