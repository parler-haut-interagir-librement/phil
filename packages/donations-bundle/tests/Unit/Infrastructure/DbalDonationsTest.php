<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\DonationsBundle\Infrastructure\Doctrine\Rows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalDonations::class)]
#[CoversClass(DonationTables::class)]
#[CoversClass(Rows::class)]
final class DbalDonationsTest extends DonationRepositoryContract
{
    #[Override]
    protected function repository(): DonationRepository
    {
        return new DbalDonations(SqliteConnection::withTables());
    }

    /**
     * @param array<string, ?string> $tribute
     */
    #[DataProvider('halfTributes')]
    public function testARowWithHalfATributeHasNone(array $tribute): void
    {
        $connection = SqliteConnection::withTables();
        $connection->insert(DonationTables::DONATION, $tribute + [
            'id' => 'A-1#1',
            'fund' => 'general',
            'amount' => 2_500,
            'refunded' => 0,
            'currency' => 'CAD',
            'frequency' => 'one_time',
            'order_number' => 'A-1',
            'received_at' => '2026-12-01 10:00:00',
            'public_message' => 0,
            'anonymous' => 0,
        ]);

        self::assertNull(new DbalDonations($connection)->find('A-1#1')?->tribute);
    }

    /**
     * @return iterable<string, array{array<string, ?string>}>
     */
    public static function halfTributes(): iterable
    {
        yield 'a kind without a name' => [['tribute_kind' => 'honour', 'tribute_name' => null]];
        yield 'a name without a kind' => [['tribute_kind' => null, 'tribute_name' => 'Jeanne']];
    }
}
