<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Integration;

use Override;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Simultaneous saves on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineWikiRepository::class)]
final class PostgreSqlConcurrentSavesTest extends ServerConcurrentSavesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    #[Override]
    protected function impatience(): string
    {
        return "SET lock_timeout = '1s'";
    }
}
