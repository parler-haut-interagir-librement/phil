<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Application;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * What the notice of a price increase tells one subscriber, if sent at the moment it was drawn up for: the price they
 * pay and the new one, when the new one applies to them, and until when they may refuse it and cancel without charge.
 *
 * Who receives it is the subscriber, or `payer` when someone else pays the renewals — the buyer of a gift.
 */
final readonly class PriceNotice
{
    public function __construct(
        public string $subscription,
        public string $subscriber,
        public ?string $payer,
        public string $offerCode,
        public Money $currentPrice,
        public Money $newPrice,
        public DateTimeImmutable $risesAt,
        public DateTimeImmutable $refuseBy,
    ) {
    }
}
