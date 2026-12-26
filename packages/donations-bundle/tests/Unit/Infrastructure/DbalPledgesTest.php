<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\DonationsBundle\Infrastructure\Doctrine\Rows;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalPledges::class)]
#[CoversClass(DonationTables::class)]
#[CoversClass(Rows::class)]
final class DbalPledgesTest extends PledgeRepositoryContract
{
    #[Override]
    protected function repository(): PledgeRepository
    {
        return new DbalPledges(SqliteConnection::withTables());
    }

    /**
     * PostgreSQL refuses the empty string a driver makes of a `false` written without its type.
     */
    public function testAnonymityIsWrittenAsABoolean(): void
    {
        $connection = SqliteConnection::withTables();
        new DbalPledges($connection)->add(Gifts::pledge());

        self::assertSame(0, $connection->fetchOne('SELECT anonymous FROM '.DonationTables::PLEDGE));
    }
}
