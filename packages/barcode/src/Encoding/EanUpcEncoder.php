<?php

declare(strict_types=1);

namespace Phil\Barcode\Encoding;

/**
 * The modules of the EAN/UPC family: each digit seven modules in one of three sets — L and G on the left, R on the
 * right — between guard bars. The first digit of an EAN-13 is not drawn: it chooses which digits of the left half
 * are written in G. A UPC-E writes its six digits in L or G as its number system and check digit choose.
 *
 * @internal
 */
final class EanUpcEncoder
{
    private const array L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

    /** The sets of the left half of an EAN-13, by its first digit. */
    private const array EAN13_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

    /** The sets of a UPC-E of number system 0, by its check digit; number system 1 takes the other set each time. */
    private const array UPCE_PARITY = ['GGGLLL', 'GGLGLL', 'GGLLGL', 'GGLLLG', 'GLGGLL', 'GLLGGL', 'GLLLGG', 'GLGLGL', 'GLGLLG', 'GLLGLG'];

    /**
     * The 95 modules of an EAN-13 of thirteen digits.
     */
    public static function ean13(string $digits): string
    {
        return '101'.self::half(substr($digits, 1, 6), self::EAN13_PARITY[(int) $digits[0]]).'01010'.self::half(substr($digits, 7), 'RRRRRR').'101';
    }

    /**
     * The 67 modules of an EAN-8 of eight digits.
     */
    public static function ean8(string $digits): string
    {
        return '101'.self::half(substr($digits, 0, 4), 'LLLL').'01010'.self::half(substr($digits, 4), 'RRRR').'101';
    }

    /**
     * The 51 modules of a UPC-E of eight digits, number system and check digit included.
     */
    public static function upcE(string $digits): string
    {
        $parity = self::UPCE_PARITY[(int) $digits[7]];

        if ('1' === $digits[0]) {
            $parity = strtr($parity, 'LG', 'GL');
        }

        return '101'.self::half(substr($digits, 1, 6), $parity).'010101';
    }

    /**
     * The modules of digits each in the set its letter names.
     */
    private static function half(string $digits, string $sets): string
    {
        $modules = '';

        foreach (str_split($digits) as $i => $digit) {
            $l = self::L[(int) $digit];
            $modules .= match ($sets[$i]) {
                'L' => $l,
                'R' => strtr($l, '01', '10'),
                default => strrev(strtr($l, '01', '10')),
            };
        }

        return $modules;
    }
}
