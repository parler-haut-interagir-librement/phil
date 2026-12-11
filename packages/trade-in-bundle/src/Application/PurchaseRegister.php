<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application;

use DateTimeImmutable;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;

/**
 * The register of purchases some laws on second-hand dealers require: every paid trade-in whose seller's identity was
 * checked, with the items, their condition and what was paid. How long it is kept, and who reads it, is the shop's.
 */
final readonly class PurchaseRegister
{
    public function __construct(
        private TradeInRepository $tradeIns,
    ) {
    }

    /**
     * @return list<TradeIn> from `$from` included to `$until` excluded, in the order they were paid
     */
    public function entries(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return array_values(array_filter(
            $this->tradeIns->paidBetween($from, $until),
            static fn (TradeIn $tradeIn): bool => $tradeIn->seller() instanceof SellerIdentity,
        ));
    }
}
