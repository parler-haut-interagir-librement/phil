<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Infrastructure\Storage\TradeInDocument;

/**
 * The trade-ins kept as their documents, for tests and the memory store: each one read is a copy, as from a database.
 */
final class InMemoryTradeInRepository implements TradeInRepository
{
    /** @var array<string, string> */
    private array $documents = [];

    #[Override]
    public function save(TradeIn $tradeIn): void
    {
        $this->documents[$tradeIn->id] = TradeInDocument::encode($tradeIn);
    }

    #[Override]
    public function find(string $id): ?TradeIn
    {
        return isset($this->documents[$id]) ? TradeInDocument::decode($id, $this->documents[$id]) : null;
    }

    #[Override]
    public function ofHolder(string $holder): array
    {
        $tradeIns = array_filter($this->all(), static fn (TradeIn $tradeIn): bool => $tradeIn->holder === $holder);
        usort($tradeIns, static fn (TradeIn $one, TradeIn $other): int => $one->id <=> $other->id);

        return $tradeIns;
    }

    #[Override]
    public function paidBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $paid = array_filter($this->all(), static fn (TradeIn $tradeIn): bool => TradeInStatus::Paid === $tradeIn->status() && $tradeIn->closedAt() >= $from && $tradeIn->closedAt() < $until);
        usort($paid, static fn (TradeIn $one, TradeIn $other): int => [$one->closedAt(), $one->id] <=> [$other->closedAt(), $other->id]);

        return $paid;
    }

    public function reset(): void
    {
        $this->documents = [];
    }

    /**
     * @return list<TradeIn>
     */
    private function all(): array
    {
        return array_map(TradeInDocument::decode(...), array_keys($this->documents), $this->documents);
    }
}
