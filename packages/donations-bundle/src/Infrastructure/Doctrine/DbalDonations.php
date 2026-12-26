<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The gifts in `phil_donation`, through DBAL.
 */
final readonly class DbalDonations implements DonationRepository
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    #[Override]
    public function find(string $id): ?Donation
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.DonationTables::DONATION.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->donation($row);
    }

    #[Override]
    public function add(Donation $donation): void
    {
        $this->rows->put(DonationTables::DONATION, ['id' => $donation->id], [
            'fund' => $donation->fund,
            'amount' => $donation->amount->minorUnits,
            'refunded' => $donation->refunded()->minorUnits,
            'currency' => $donation->amount->currency->code,
            'frequency' => $donation->frequency->value,
            'order_number' => $donation->orderNumber,
            'customer' => $donation->customer,
            'received_at' => $donation->receivedAt,
            'pledge' => $donation->pledge,
            'tribute_kind' => $donation->tribute?->kind->value,
            'tribute_name' => $donation->tribute?->name,
            'tribute_notify' => $donation->tribute?->notify,
            'message' => $donation->message,
            'public_message' => $donation->publicMessage,
            'anonymous' => $donation->anonymous,
            'tax_receipt' => $donation->taxReceipt(),
        ], ['received_at' => Types::DATETIME_UTC_IMMUTABLE, 'public_message' => Types::BOOLEAN, 'anonymous' => Types::BOOLEAN]);
    }

    #[Override]
    public function change(string $id, callable $change): ?Donation
    {
        return $this->changeAll([$id], static function (array $donations) use ($change): void {
            foreach ($donations as $donation) {
                $change($donation);
            }
        })[0] ?? null;
    }

    #[Override]
    public function changeAll(array $ids, callable $change): array
    {
        return $this->connection->transactional(function () use ($ids, $change): array {
            // One order for every caller, so that two changes of the same gifts wait for each other instead of locking up.
            $query = $this->connection->createQueryBuilder()->select('*')->from(DonationTables::DONATION)
                ->where('id IN (:ids)')->setParameter('ids', $ids, ArrayParameterType::STRING)->orderBy('id');

            // SQLite has no row lock: it lets one connection write at a time.
            if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
                $query->forUpdate();
            }

            $donations = [];

            foreach ($query->fetchAllAssociative() as $row) {
                $donations[] = $this->donation($row);
            }

            $change($donations);

            foreach ($donations as $donation) {
                $this->add($donation);
            }

            return $donations;
        });
    }

    #[Override]
    public function withoutTaxReceipt(DateTimeImmutable $from, DateTimeImmutable $before): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.DonationTables::DONATION.' WHERE tax_receipt IS NULL AND amount > refunded AND received_at >= ? AND received_at < ? ORDER BY received_at, id',
            [$from, $before],
            [Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE],
        );

        return array_map($this->donation(...), $rows);
    }

    #[Override]
    public function ofTaxReceipt(string $serialNumber): ?Donation
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.DonationTables::DONATION.' WHERE tax_receipt = ? ORDER BY received_at, id', [$serialNumber]);

        return false === $row ? null : $this->donation($row);
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.DonationTables::DONATION.' WHERE customer = ? ORDER BY received_at, id', [$customer]);

        return array_map($this->donation(...), $rows);
    }

    #[Override]
    public function ofTributeAddress(string $address): array
    {
        $address = strtolower($address);
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.DonationTables::DONATION.' WHERE LOWER(tribute_notify) = ? ORDER BY received_at, id', [$address]);

        return array_map($this->donation(...), $rows);
    }

    #[Override]
    public function forgetTributeAddresses(DateTimeImmutable $before): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE '.DonationTables::DONATION.' SET tribute_notify = NULL WHERE tribute_notify IS NOT NULL AND received_at < ?',
            [$before],
            [Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function ofOrder(string $orderNumber): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM '.DonationTables::DONATION.' WHERE order_number = ?', [$orderNumber]);
        $donations = array_map($this->donation(...), $rows);

        // Sorted as numbers, the tenth line comes after the ninth.
        usort($donations, static fn (Donation $a, Donation $b): int => $a->position() <=> $b->position());

        return $donations;
    }

    #[Override]
    public function collected(string $fund, Currency $currency, ?DateTimeImmutable $since = null, ?Frequency $frequency = null): Money
    {
        $sql = 'SELECT COALESCE(SUM(amount - refunded), 0) FROM '.DonationTables::DONATION.' WHERE fund = ? AND currency = ?';
        $parameters = [$fund, $currency->code];
        $types = [Types::STRING, Types::STRING];

        if ($since instanceof DateTimeImmutable) {
            $sql .= ' AND received_at >= ?';
            $parameters[] = $since;
            $types[] = Types::DATETIME_UTC_IMMUTABLE;
        }

        if ($frequency instanceof Frequency) {
            $sql .= ' AND frequency = ?';
            $parameters[] = $frequency->value;
            $types[] = Types::STRING;
        }

        return Money::of(Rows::int($this->connection->fetchOne($sql, $parameters, $types)), $currency);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function donation(array $row): Donation
    {
        $currency = Currency::of(Rows::text($row['currency']));
        $kind = TributeKind::tryFrom(Rows::text($row['tribute_kind']));
        $name = Rows::nullableText($row['tribute_name']);

        return new Donation(
            Rows::text($row['id']),
            Rows::text($row['fund']),
            Money::of(Rows::int($row['amount']), $currency),
            Frequency::from(Rows::text($row['frequency'])),
            Rows::text($row['order_number']),
            Rows::nullableText($row['customer']),
            $this->rows->moment($row['received_at']),
            Rows::nullableText($row['pledge']),
            null === $kind || null === $name ? null : new Tribute($kind, $name, Rows::nullableText($row['tribute_notify'])),
            Rows::nullableText($row['message']),
            Rows::bool($row['public_message']),
            Rows::bool($row['anonymous']),
            Money::of(Rows::int($row['refunded']), $currency),
            Rows::nullableText($row['tax_receipt']),
        );
    }
}
