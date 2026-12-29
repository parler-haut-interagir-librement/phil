<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Integration;

use Override;
use Phil\TranslationBundle\Infrastructure\Doctrine\DoctrineSegmentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * On MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineSegmentRepository::class)]
final class MySqlSegmentLockTest extends ServerSegmentLockTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    #[Override]
    protected function impatience(): string
    {
        return 'SET SESSION innodb_lock_wait_timeout = 1';
    }
}
