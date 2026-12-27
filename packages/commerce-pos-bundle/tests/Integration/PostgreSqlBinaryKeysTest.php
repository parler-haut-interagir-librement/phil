<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Integration;

use Override;
use Phil\CommercePosBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommercePosBundle\Infrastructure\Doctrine\DoctrinePosRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collations are deterministic.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrinePosRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
