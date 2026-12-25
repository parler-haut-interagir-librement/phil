<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The carpool on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversNamespace('Phil\CarpoolBundle')]
#[Group('postgresql')]
final class PostgreSqlCarpoolTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
