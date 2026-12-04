<?php

declare(strict_types=1);

namespace Phil\Barcode;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * The check digits of the codes: the GS1 modulo 10 of every GTIN, SSCC and GLN, and the modulo 11 of an ISBN-10.
 */
final class CheckDigit
{
    /**
     * The GS1 check digit of digits written without it: from the right, weights 3 and 1 in turn, the digit that
     * brings the sum to a multiple of ten.
     *
     * @throws InvalidBarcode when the text is empty or holds anything but digits
     */
    public static function gs1(string $digits): int
    {
        if (1 !== preg_match('/^\d{1,32}$/D', $digits)) {
            throw InvalidBarcode::of('digits of a GS1 key', '1 to 32 digits', $digits);
        }

        $sum = 0;
        $weight = 3;

        for ($i = \strlen($digits) - 1; $i >= 0; --$i) {
            $sum += $weight * (int) $digits[$i];
            $weight = 4 - $weight;
        }

        return (10 - $sum % 10) % 10;
    }

    /**
     * Whether the last digit is the GS1 check digit of the others.
     */
    public static function isValidGs1(string $digits): bool
    {
        return 1 === preg_match('/^\d{2,33}$/D', $digits) && self::gs1(substr($digits, 0, -1)) === (int) substr($digits, -1);
    }

    /**
     * The check character of the nine first digits of an ISBN-10: weights 10 down to 2, the digit that brings the sum
     * to a multiple of eleven, `X` for ten.
     *
     * @throws InvalidBarcode when the text is not nine digits
     */
    public static function isbn10(string $nine): string
    {
        if (1 !== preg_match('/^\d{9}$/D', $nine)) {
            throw InvalidBarcode::of('first digits of an ISBN-10', 'nine digits', $nine);
        }

        $sum = 0;

        foreach (str_split($nine) as $i => $digit) {
            $sum += (10 - $i) * (int) $digit;
        }

        $check = (11 - $sum % 11) % 11;

        return 10 === $check ? 'X' : (string) $check;
    }
}
