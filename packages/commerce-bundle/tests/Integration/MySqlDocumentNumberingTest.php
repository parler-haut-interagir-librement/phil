<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use Override;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDocumentNumbering;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The document numbers on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineDocumentNumbering::class)]
final class MySqlDocumentNumberingTest extends ServerDocumentNumberingTestCase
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
