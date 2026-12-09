<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use DateTimeImmutable;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Money;

/**
 * One use of a code, counted when the order it gave a discount to was placed, and given back if the order is
 * cancelled. An order uses a code once.
 */
final readonly class Redemption
{
    /**
     * @param string      $order    the application's reference of the order
     * @param string|null $customer the stable identifier of who placed it
     * @param Money       $discount the discount given, zero for an offer that unlocks items
     */
    public function __construct(
        public Code $code,
        public string $order,
        public ?string $customer,
        public Money $discount,
        public DateTimeImmutable $redeemedAt,
    ) {
        if ('' === $order || \strlen($order) > 128) {
            throw InvalidCoupon::because('An order is named by 1 to 128 bytes.');
        }

        if ($discount->isNegative()) {
            throw InvalidCoupon::because('A discount is zero or more.');
        }
    }
}
