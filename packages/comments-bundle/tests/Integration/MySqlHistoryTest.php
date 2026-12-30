<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Integration;

use Override;
use Phil\CommentsBundle\Infrastructure\Doctrine\DoctrineCommentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The former texts on MySQL 8.4 or MariaDB 11.8, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineCommentRepository::class)]
final class MySqlHistoryTest extends ServerHistoryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
