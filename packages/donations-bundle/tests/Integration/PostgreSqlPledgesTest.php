<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\PledgeRepositoryContract;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The pledges on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DbalPledges::class)]
#[CoversClass(DonationTables::class)]
#[Group('postgresql')]
final class PostgreSqlPledgesTest extends PledgeRepositoryContract
{
    private ?Connection $connection = null;

    #[Override]
    protected function tearDown(): void
    {
        Server::drop($this->connection);
        $this->connection?->close();
    }

    #[Override]
    protected function repository(): PledgeRepository
    {
        return new DbalPledges($this->connection = Server::withTables('PHIL_TEST_POSTGRESQL_URL'));
    }
}
