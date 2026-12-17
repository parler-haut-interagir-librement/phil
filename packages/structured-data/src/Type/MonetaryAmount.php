<?php

declare(strict_types=1);

namespace Phil\StructuredData\Type;

use Phil\StructuredData\Node;

/**
 * A `MonetaryAmount`: an amount, or a range of amounts, in a currency — each as a text with a dot, such as "74.99",
 * so that no rounding of a float changes it. Both bounds of a range are included.
 */
final class MonetaryAmount
{
    /**
     * @param array<string, mixed> $properties the other properties, which the named ones replace
     */
    public static function of(
        string $currency,
        string|int|null $value = null,
        string|int|null $minValue = null,
        string|int|null $maxValue = null,
        array $properties = [],
    ): Node {
        return Node::of('MonetaryAmount', Properties::merge($properties, [
            'currency' => $currency,
            'value' => $value,
            'minValue' => $minValue,
            'maxValue' => $maxValue,
        ]));
    }
}
