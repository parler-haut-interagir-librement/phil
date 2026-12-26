<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Integration;

use Override;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The gifts on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalDonations::class)]
#[CoversClass(DonationTables::class)]
#[Group('postgresql')]
final class PostgreSqlDonationsTest extends ServerDonations
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
