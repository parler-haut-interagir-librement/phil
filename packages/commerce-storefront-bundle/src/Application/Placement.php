<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;

/**
 * What placing an order gave: the order's number, how the payment goes on, and whether the same submission came
 * before. A repeat has no payment to go on with, unless the first submission stopped before it started one.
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
