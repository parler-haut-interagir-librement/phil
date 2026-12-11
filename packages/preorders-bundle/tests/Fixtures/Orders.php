<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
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
     * @param array<string, int> $lines the quantity by product identifier, each at 10.00 CAD
     */
    public static function placed(string $number, array $lines = ['book' => 1], ?DateTimeImmutable $at = null): Order
    {
        $order = Order::open($number, Currency::of('CAD'));

        foreach ($lines as $id => $quantity) {
            $price = Money::of(1_000, Currency::of('CAD'));
            $order->add(Sellable::of(SellableReference::of('product', (string) $id), (string) $id, $price, 'standard'), $quantity, $price);
        }

        $order->place($at ?? new DateTimeImmutable('2026-12-01 10:00:00'));

        return $order;
    }

    /**
     * @param array<string, array{int, int}> $lines the quantity and unit price in cents by product identifier
     * @param int                            $tax   a tax added to the order, in cents
     */
    public static function priced(string $number, array $lines, int $tax = 0): Order
    {
        $order = Order::open($number, Currency::of('CAD'));

        foreach ($lines as $id => [$quantity, $cents]) {
            $price = Money::of($cents, Currency::of('CAD'));
            $order->add(Sellable::of(SellableReference::of('product', (string) $id), (string) $id, $price, 'standard'), $quantity, $price);
        }

        if (0 !== $tax) {
            $order->replaceAdjustments(AdjustmentType::Tax, [Adjustment::of(AdjustmentType::Tax, 'Tax', Money::of($tax, Currency::of('CAD')))]);
        }

        $order->place(new DateTimeImmutable('2026-12-01 10:00:00'));

        return $order;
    }

    public static function reference(string $id): string
    {
        return SellableReference::of('product', $id)->value();
    }
}
