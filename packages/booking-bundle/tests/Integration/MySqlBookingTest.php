<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The bookings on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\BookingBundle')]
#[Group('mysql')]
final class MySqlBookingTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
