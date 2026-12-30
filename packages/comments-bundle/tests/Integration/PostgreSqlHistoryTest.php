<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Integration;

use Override;
use Phil\CommentsBundle\Infrastructure\Doctrine\DoctrineCommentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The former texts on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineCommentRepository::class)]
final class PostgreSqlHistoryTest extends ServerHistoryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
