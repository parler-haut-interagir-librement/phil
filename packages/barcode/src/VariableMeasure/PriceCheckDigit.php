<?php

declare(strict_types=1);

namespace Phil\Barcode\VariableMeasure;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * The check digit GS1 gives the price or weight of four or five digits written in a store's own code, so that a
 * till catches a misread value even when the code's own check digit still matches. Each digit is weighted by one of
 * four tables — `2-`, `3`, `5+` and `5-` — whose products keep their last digit.
 */
final class PriceCheckDigit
{
    private const array WEIGHT_2_MINUS = [0, 2, 4, 6, 8, 9, 1, 3, 5, 7];

    private const array WEIGHT_3 = [0, 3, 6, 9, 2, 5, 8, 1, 4, 7];

    private const array WEIGHT_5_PLUS = [0, 5, 1, 6, 2, 7, 3, 8, 4, 9];

    private const array WEIGHT_5_MINUS = [0, 5, 9, 4, 8, 3, 7, 2, 6, 1];

    /**
     * The check digit of a value of four or five digits.
     *
     * @throws InvalidBarcode when the value is not four or five digits
     */
    public static function of(string $value): int
    {
        return match (true) {
            1 === preg_match('/^\d{4}$/D', $value) => self::four($value),
            1 === preg_match('/^\d{5}$/D', $value) => self::five($value),
            default => throw InvalidBarcode::of('value under a price check digit', 'four or five digits', $value),
        };
    }

    /**
     * Weights 2-, 2-, 3 and 5-; the sum times three, its last digit.
     */
    private static function four(string $value): int
    {
        $sum = self::WEIGHT_2_MINUS[(int) $value[0]] + self::WEIGHT_2_MINUS[(int) $value[1]] + self::WEIGHT_3[(int) $value[2]] + self::WEIGHT_5_MINUS[(int) $value[3]];

        return $sum * 3 % 10;
    }

    /**
     * Weights 5+, 2-, 5-, 5+ and 2-; the digit whose 5- product completes the sum to a multiple of ten.
     */
    private static function five(string $value): int
    {
        $sum = self::WEIGHT_5_PLUS[(int) $value[0]] + self::WEIGHT_2_MINUS[(int) $value[1]] + self::WEIGHT_5_MINUS[(int) $value[2]] + self::WEIGHT_5_PLUS[(int) $value[3]] + self::WEIGHT_2_MINUS[(int) $value[4]];

        return (int) array_search((10 - $sum % 10) % 10, self::WEIGHT_5_MINUS, true);
    }
}
