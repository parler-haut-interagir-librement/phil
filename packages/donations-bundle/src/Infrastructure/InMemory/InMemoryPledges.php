<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\InMemory;

use DateTimeImmutable;
use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;

/**
 * The monthly pledges kept in memory, for tests and for an application that stores them its own way.
 */
final class InMemoryPledges implements PledgeRepository
{
    /** @var array<string, Pledge> */
    private array $pledges = [];

    #[Override]
    public function find(string $id): ?Pledge
    {
        return $this->pledges[$id] ?? null;
    }

    #[Override]
    public function add(Pledge $pledge): void
    {
        $this->pledges[$pledge->id] = $pledge;
    }

    #[Override]
    public function active(string $fund): array
    {
        return $this->sorted(
            static fn (Pledge $pledge): bool => $pledge->fund === $fund && PledgeStatus::Active === $pledge->status(),
            static fn (Pledge $a, Pledge $b): int => [$a->startedAt, $a->id] <=> [$b->startedAt, $b->id],
        );
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return \array_slice($this->sorted(
            static fn (Pledge $pledge): bool => $pledge->isDueAt($now),
            static fn (Pledge $a, Pledge $b): int => [$a->nextDueAt(), $a->id] <=> [$b->nextDueAt(), $b->id],
        ), 0, max(0, $limit));
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        return $this->sorted(
            static fn (Pledge $pledge): bool => $pledge->customer === $customer,
            static fn (Pledge $a, Pledge $b): int => [$a->startedAt, $a->id] <=> [$b->startedAt, $b->id],
        );
    }

    /**
     * @param callable(Pledge): bool        $keep
     * @param callable(Pledge, Pledge): int $order
     *
     * @return list<Pledge>
     */
    private function sorted(callable $keep, callable $order): array
    {
        $kept = array_filter($this->pledges, $keep);
        usort($kept, $order);

        return $kept;
    }
}
