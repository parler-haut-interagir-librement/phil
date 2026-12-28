<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Integration;

use Override;
use Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, whose default collation is deterministic: the columns keep it and still tell the
 * identifiers apart.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineExpenseRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
