<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Integration;

use Override;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The former texts on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineForumRepository::class)]
#[Group('postgresql')]
final class PostgreSqlHistoryTest extends ServerHistoryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
