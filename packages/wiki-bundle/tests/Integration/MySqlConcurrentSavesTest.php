<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Integration;

use Override;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Simultaneous saves on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineWikiRepository::class)]
final class MySqlConcurrentSavesTest extends ServerConcurrentSavesTestCase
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
