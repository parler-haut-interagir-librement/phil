<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Integration;

use Override;
use Phil\LicensingBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LicensingBundle\Infrastructure\Doctrine\DoctrineLicenseDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, whose default collation is deterministic: the columns keep it and still tell the
 * identifiers apart.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineLicenseDeclarations::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
