<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\InMemory;

use DateTimeImmutable;
use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The gifts kept in memory, for tests and for an application that stores them its own way.
 */
final class InMemoryDonations implements DonationRepository
{
    /** @var array<string, Donation> */
    private array $donations = [];

    #[Override]
    public function find(string $id): ?Donation
    {
        return $this->donations[$id] ?? null;
    }

    #[Override]
    public function add(Donation $donation): void
    {
        $this->donations[$donation->id] = $donation;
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
        $ids = array_unique($ids);
        sort($ids, \SORT_STRING);
        $donations = array_map(static fn (Donation $donation): Donation => clone $donation, array_values(array_filter(array_map($this->find(...), $ids))));
        $change($donations);
        array_walk($donations, $this->add(...));

        return $donations;
    }

    #[Override]
    public function withoutTaxReceipt(DateTimeImmutable $from, DateTimeImmutable $before): array
    {
        return $this->sorted(static fn (Donation $donation): bool => null === $donation->taxReceipt() && $donation->net()->isPositive() && $donation->receivedAt >= $from && $donation->receivedAt < $before);
    }

    #[Override]
    public function ofTaxReceipt(string $serialNumber): ?Donation
    {
        return $this->sorted(static fn (Donation $donation): bool => $donation->taxReceipt() === $serialNumber)[0] ?? null;
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        return $this->sorted(static fn (Donation $donation): bool => $donation->customer === $customer);
    }

    #[Override]
    public function ofTributeAddress(string $address): array
    {
        $address = strtolower($address);

        return $this->sorted(static fn (Donation $donation): bool => isset($donation->tribute->notify) && strtolower($donation->tribute->notify) === $address);
    }

    #[Override]
    public function forgetTributeAddresses(DateTimeImmutable $before): int
    {
        $held = $this->sorted(static fn (Donation $donation): bool => isset($donation->tribute->notify) && $donation->receivedAt < $before);

        foreach ($held as $donation) {
            $donation->forgetTributeAddress();
        }

        return \count($held);
    }

    #[Override]
    public function ofOrder(string $orderNumber): array
    {
        $donations = array_filter($this->donations, static fn (Donation $donation): bool => $donation->orderNumber === $orderNumber);
        usort($donations, static fn (Donation $a, Donation $b): int => $a->position() <=> $b->position());

        return $donations;
    }

    #[Override]
    public function collected(string $fund, Currency $currency, ?DateTimeImmutable $since = null, ?Frequency $frequency = null): Money
    {
        $total = Money::zero($currency);

        foreach ($this->donations as $donation) {
            if ($donation->fund === $fund
                && $donation->amount->currency->equals($currency)
                && (!$since instanceof DateTimeImmutable || $donation->receivedAt >= $since)
                && (!$frequency instanceof Frequency || $donation->frequency === $frequency)) {
                $total = $total->add($donation->net());
            }
        }

        return $total;
    }

    /**
     * @param callable(Donation): bool $keep
     *
     * @return list<Donation>
     */
    private function sorted(callable $keep): array
    {
        $kept = array_filter($this->donations, $keep);
        usort($kept, static fn (Donation $a, Donation $b): int => [$a->receivedAt, $a->id] <=> [$b->receivedAt, $b->id]);

        return $kept;
    }
}
