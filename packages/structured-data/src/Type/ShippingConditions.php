<?php

declare(strict_types=1);

namespace Phil\StructuredData\Type;

use Phil\StructuredData\Exception\InvalidStructuredData;
use Phil\StructuredData\Node;
use Phil\StructuredData\Reference;

/**
 * The `ShippingConditions` of a `ShippingService`: what shipping costs to a destination, for an order whose value is
 * within a range. Google reads them under `hasShippingService` of the `Organization` or of an `Offer`.
 *
 * @see https://developers.google.com/search/docs/appearance/structured-data/shipping-policy
 */
final class ShippingConditions
{
    /**
     * @param Node|null            $orderValue a `MonetaryAmount` with `minValue`, `maxValue` or both, each included
     * @param Node|null            $rate       a `MonetaryAmount` with its `value`: what shipping costs
     * @param array<string, mixed> $properties the other properties, which the named ones replace
     */
    public static function of(
        Node|Reference|null $shippingDestination = null,
        ?Node $rate = null,
        ?Node $orderValue = null,
        bool $doesNotShip = false,
        array $properties = [],
    ): Node {
        return Node::of('ShippingConditions', Properties::merge($properties, [
            'shippingDestination' => $shippingDestination,
            'shippingRate' => $rate,
            'orderValue' => $orderValue,
            'doesNotShip' => $doesNotShip ? true : null,
        ]));
    }

    /**
     * The two conditions of free shipping from a threshold: below it, the rate; from it, nothing. The range below ends
     * one smallest unit of the currency under the threshold — 74.99 under 75.00 —, because both bounds of a range are
     * included: an order of exactly the threshold falls in the free range only, as the checkout reads it.
     *
     * @param string $threshold      the order value from which shipping is free, such as "75" or "75.00"
     * @param string $rate           what shipping costs below the threshold, such as "9.99"
     * @param int    $fractionDigits the digits of the currency's smallest unit: 2 for CAD, 0 for JPY, 3 for TND
     *
     * @return array{Node, Node} the condition below the threshold, then the one from it
     */
    public static function freeFrom(
        string $threshold,
        string $currency,
        string $rate,
        Node|Reference|null $shippingDestination = null,
        int $fractionDigits = 2,
    ): array {
        if ($fractionDigits < 0 || $fractionDigits > 4) {
            throw InvalidStructuredData::because(\sprintf('A currency has from 0 to 4 fraction digits; %d is not.', $fractionDigits));
        }

        $minor = self::minorUnits($threshold, $fractionDigits);
        self::minorUnits($rate, $fractionDigits);

        if (0 === $minor) {
            throw InvalidStructuredData::because('A free shipping threshold of zero leaves no order below it: give one condition with a rate of 0.');
        }

        return [
            self::of($shippingDestination, MonetaryAmount::of($currency, $rate), MonetaryAmount::of($currency, minValue: self::format(0, $fractionDigits), maxValue: self::format($minor - 1, $fractionDigits))),
            self::of($shippingDestination, MonetaryAmount::of($currency, self::format(0, $fractionDigits)), MonetaryAmount::of($currency, minValue: self::format($minor, $fractionDigits))),
        ];
    }

    private static function minorUnits(string $amount, int $fractionDigits): int
    {
        if (1 !== preg_match('/^(\d{1,12})(?:\.(\d+))?$/D', $amount, $parts) || \strlen($parts[2] ?? '') > $fractionDigits) {
            throw InvalidStructuredData::because(\sprintf('An amount is a number with a dot and at most %d fraction digits; "%s" is not.', $fractionDigits, $amount));
        }

        return (int) ($parts[1].str_pad($parts[2] ?? '', $fractionDigits, '0'));
    }

    private static function format(int $minor, int $fractionDigits): string
    {
        if (0 === $fractionDigits) {
            return (string) $minor;
        }

        $digits = str_pad((string) $minor, $fractionDigits + 1, '0', \STR_PAD_LEFT);

        return substr($digits, 0, -$fractionDigits).'.'.substr($digits, -$fractionDigits);
    }
}
