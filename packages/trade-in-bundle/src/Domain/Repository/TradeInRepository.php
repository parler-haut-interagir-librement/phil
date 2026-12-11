<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\TradeInBundle\Domain\Model\TradeIn;

interface TradeInRepository
{
    public function save(TradeIn $tradeIn): void;

    public function find(string $id): ?TradeIn;

    /**
     * @return list<TradeIn> the seller's trade-ins, in the order of their identifiers: oldest first, as the desk gives UUIDv7
     */
    public function ofHolder(string $holder): array;

    /**
     * @return list<TradeIn> the trade-ins paid from `$from` included to `$until` excluded, in the order they were paid
     */
    public function paidBetween(DateTimeImmutable $from, DateTimeImmutable $until): array;
}
