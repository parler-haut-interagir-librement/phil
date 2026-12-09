<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Money;

/**
 * One thing a purchase pays for, outside the catalogue: a donation, a ticket, a membership. Its reference is the
 * application's own, read by the scopes of an offer: `donation`, `ticket:early-bird`, `membership:family`.
 */
final readonly class Item
{
    public function __construct(
        public string $reference,
        public Money $amount,
    ) {
        Reference::check($reference);

        if ($amount->isNegative()) {
            throw InvalidCoupon::because(\sprintf('The item %s costs nothing or more.', $reference));
        }
    }
}
