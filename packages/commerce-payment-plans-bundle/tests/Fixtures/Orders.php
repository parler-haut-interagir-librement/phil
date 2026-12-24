<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Placed orders of the commerce core, for the tests.
 */
final class Orders
{
    /**
     * An order of one line whose total is `$minorUnits` cents, in CAD.
     */
    public static function placed(string $number, int $minorUnits = 10_000, ?DateTimeImmutable $at = null): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $price = Money::of($minorUnits, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'bike'), 'Bike', $price, 'standard'), 1, $price);
        $order->place($at ?? new DateTimeImmutable('2026-12-01 10:00:00'));

        return $order;
    }
}
