<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;

/**
 * What the review page shows of an order, as a SHA-256: the page posts it back, and the order is placed only when it is
 * still the same. It protects no secret and is never stored.
 */
final readonly class ReviewFingerprint
{
    public static function of(Order $order, Checkout $checkout): string
    {
        $lines = array_map(static fn (OrderLine $line): string => self::encode([$line->reference->value(), $line->description, $line->quantity, $line->unitPrice->minorUnits]), $order->lines());
        // A neutral adjustment changes nothing the buyer pays.
        $adjustments = array_map(
            static fn (Adjustment $adjustment): string => self::encode([$adjustment->type->value, $adjustment->label, $adjustment->amount->minorUnits, $adjustment->line?->value()]),
            array_filter($order->adjustments(), static fn (Adjustment $adjustment): bool => !$adjustment->neutral),
        );
        // Their order tells the buyer nothing, and a store may give them back in another.
        sort($lines);
        sort($adjustments);

        return hash('sha256', self::encode([
            $order->number,
            $order->currency->code,
            $order->total()->minorUnits,
            $order->deliveryMethod(),
            $checkout->email()?->value,
            $checkout->address()?->toArray(),
            $lines,
            $adjustments,
        ]));
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function encode(array $values): string
    {
        return json_encode($values, \JSON_THROW_ON_ERROR);
    }
}
