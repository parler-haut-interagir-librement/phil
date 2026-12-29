<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Integration;

use Override;
use Phil\TranslationBundle\Infrastructure\Doctrine\DoctrineSegmentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineSegmentRepository::class)]
final class PostgreSqlSegmentLockTest extends ServerSegmentLockTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    #[Override]
    protected function impatience(): string
    {
        return "SET lock_timeout = '200ms'";
    }
}
