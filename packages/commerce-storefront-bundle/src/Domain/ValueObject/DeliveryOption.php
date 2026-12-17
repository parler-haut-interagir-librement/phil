<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\ValueObject;

use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\Money\Money;

/**
 * A way to deliver an order the buyer may choose at checkout: the code the order keeps as its delivery method, the
 * label shown, and what it costs that order.
 */
final readonly class DeliveryOption
{
    private function __construct(
        public string $code,
        public string $label,
        public Money $cost,
    ) {
    }

    /**
     * @throws StorefrontRefused when the code is not 1 to 64 letters, digits, `_` or `-`, or the cost is negative
     */
    public static function of(string $code, string $label, Money $cost): self
    {
        if (1 !== preg_match('/^[\w-]{1,64}$/D', $code)) {
            throw StorefrontRefused::because('A delivery method is 1 to 64 letters, digits, "_" or "-".');
        }

        if ($cost->isNegative()) {
            throw StorefrontRefused::because('A delivery method costs nothing or more.');
        }

        return new self($code, '' === trim($label) ? $code : $label, $cost);
    }
}
