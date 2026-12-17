<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;

/**
 * What placing an order gave: the order's number, how the payment goes on — none when the same submission came twice
 * and the first one already started it —, and whether this submission is that repeat.
 */
final readonly class Placement
{
    public function __construct(
        public string $orderNumber,
        public ?PaymentStart $payment,
        public bool $repeated = false,
    ) {
    }
}
