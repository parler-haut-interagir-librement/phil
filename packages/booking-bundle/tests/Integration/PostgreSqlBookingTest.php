<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The bookings on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversNamespace('Phil\BookingBundle')]
#[Group('postgresql')]
final class PostgreSqlBookingTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
