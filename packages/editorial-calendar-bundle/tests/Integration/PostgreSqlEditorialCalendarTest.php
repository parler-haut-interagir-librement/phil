<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The calendar on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversNamespace('Phil\EditorialCalendarBundle')]
#[Group('postgresql')]
final class PostgreSqlEditorialCalendarTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
