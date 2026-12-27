<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use Override;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDocumentNumbering;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The document numbers on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineDocumentNumbering::class)]
final class PostgreSqlDocumentNumberingTest extends ServerDocumentNumberingTestCase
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
