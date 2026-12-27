<?php

declare(strict_types=1);

namespace Phil\NewsletterArchiveBundle\Tests\Integration;

use Override;
use Phil\NewsletterArchiveBundle\Infrastructure\Dbal\ArchiveSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on PostgreSQL 17, at `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(ArchiveSchema::class)]
#[Group('postgresql')]
final class PostgreSqlArchiveSchemaTest extends ServerArchiveSchemaTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
