<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain;

/**
 * Where a trade-in stands: estimated from what the seller declared, priced again once the shop has seen the items, then
 * paid or declined.
 */
enum TradeInStatus: string
{
    case Quoted = 'quoted';
    case Inspected = 'inspected';
    case Paid = 'paid';
    case Declined = 'declined';

    public function isClosed(): bool
    {
        return self::Paid === $this || self::Declined === $this;
    }
}
