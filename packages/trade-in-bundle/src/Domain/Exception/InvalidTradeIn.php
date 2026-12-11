<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\Exception;

use DomainException;

/**
 * A value the bundle refuses, or a change the state of a trade-in does not allow: an item off the buylist, cash without
 * the seller's identity, a payment of a trade-in not yet inspected.
 */
final class InvalidTradeIn extends DomainException implements TradeInExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
