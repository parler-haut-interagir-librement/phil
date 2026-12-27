<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Integration;

use Override;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DoctrineCommunityCopyLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collations are deterministic.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineCommunityCopyLedger::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
