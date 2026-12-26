<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The monthly pledges in `phil_donation_pledge`, through DBAL. The start is read back in its own time zone, in which
 * the day of each month is counted.
 */
final readonly class DbalPledges implements PledgeRepository
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    #[Override]
    public function find(string $id): ?Pledge
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.DonationTables::PLEDGE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->pledge($row);
    }

    #[Override]
    public function add(Pledge $pledge): void
    {
        $this->rows->put(DonationTables::PLEDGE, ['id' => $pledge->id], [
            'fund' => $pledge->fund,
            'amount' => $pledge->amount->minorUnits,
            'currency' => $pledge->amount->currency->code,
            'customer' => $pledge->customer,
            'started_at' => $pledge->startedAt,
            'time_zone' => $pledge->startedAt->getTimezone()->getName(),
            'status' => $pledge->status()->value,
            'next_due_at' => $pledge->nextDueAt(),
            'charges' => $pledge->charges(),
            'cancelled_at' => $pledge->cancelledAt(),
            'anonymous' => $pledge->anonymous,
            'subscription' => $pledge->subscription(),
        ], [
            'anonymous' => Types::BOOLEAN,
            'started_at' => Types::DATETIME_UTC_IMMUTABLE,
            'next_due_at' => Types::DATETIME_UTC_IMMUTABLE,
            'cancelled_at' => Types::DATETIME_UTC_IMMUTABLE,
        ]);
    }

    #[Override]
    public function active(string $fund): array
    {
        return $this->pledges(
            'SELECT * FROM '.DonationTables::PLEDGE.' WHERE fund = ? AND status = ? ORDER BY started_at, id',
            [$fund, PledgeStatus::Active->value],
        );
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->pledges(
            'SELECT * FROM '.DonationTables::PLEDGE.' WHERE status = ? AND subscription IS NULL AND next_due_at <= ? ORDER BY next_due_at, id LIMIT '.max(0, $limit),
            [PledgeStatus::Active->value, $now],
            [Types::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        return $this->pledges('SELECT * FROM '.DonationTables::PLEDGE.' WHERE customer = ? ORDER BY started_at, id', [$customer]);
    }

    /**
     * @param list<mixed>  $parameters
     * @param list<string> $types
     *
     * @return list<Pledge>
     */
    private function pledges(string $sql, array $parameters, array $types = []): array
    {
        return array_map($this->pledge(...), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function pledge(array $row): Pledge
    {
        $zone = new DateTimeZone(Rows::text($row['time_zone']));
        $cancelledAt = null === $row['cancelled_at'] ? null : $this->rows->moment($row['cancelled_at']);

        return Pledge::restore(
            Rows::text($row['id']),
            Rows::text($row['fund']),
            Money::of(Rows::int($row['amount']), Currency::of(Rows::text($row['currency']))),
            Rows::nullableText($row['customer']),
            $this->rows->moment($row['started_at'])->setTimezone($zone),
            PledgeStatus::from(Rows::text($row['status'])),
            $this->rows->moment($row['next_due_at'])->setTimezone($zone),
            Rows::int($row['charges']),
            $cancelledAt,
            Rows::bool($row['anonymous']),
            Rows::nullableText($row['subscription']),
        );
    }
}
