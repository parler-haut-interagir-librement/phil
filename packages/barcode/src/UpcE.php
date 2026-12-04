<?php

declare(strict_types=1);

namespace Phil\Barcode;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * The zero-suppressed UPC-E and the UPC-A it stands for. A UPC-E has eight digits: the number system, 0 or 1, six
 * digits, and the check digit of the UPC-A. The sixth digit says where the zeros go:
 *
 * | Sixth digit | UPC-A |
 * |---|---|
 * | 0, 1, 2 | `s d1 d2 d6 0 0 0 0 d3 d4 d5 k` |
 * | 3 | `s d1 d2 d3 0 0 0 0 0 d4 d5 k` |
 * | 4 | `s d1 d2 d3 d4 0 0 0 0 0 d5 k` |
 * | 5 to 9 | `s d1 d2 d3 d4 d5 0 0 0 0 d6 k` |
 */
final class UpcE
{
    /**
     * The eight digits of a UPC-E written without its check digit, which is the UPC-A's.
     *
     * @throws InvalidBarcode when the text is not seven digits starting with 0 or 1
     */
    public static function complete(string $seven): string
    {
        if (1 !== preg_match('/^[01]\d{6}$/D', $seven)) {
            throw InvalidBarcode::of('UPC-E without its check digit', 'seven digits starting with 0 or 1', $seven);
        }

        return $seven.CheckDigit::gs1(self::body($seven));
    }

    /**
     * The UPC-A of a UPC-E, check digit included.
     *
     * @throws InvalidBarcode when the text is not eight digits starting with 0 or 1, or its check digit is wrong
     */
    public static function expand(string $upcE): string
    {
        if (1 !== preg_match('/^[01]\d{7}$/D', $upcE)) {
            throw InvalidBarcode::of('UPC-E', 'eight digits starting with 0 or 1', $upcE);
        }

        $upcA = self::body($upcE).$upcE[7];

        if (!CheckDigit::isValidGs1($upcA)) {
            throw InvalidBarcode::checkDigit('UPC-E', $upcE, (string) CheckDigit::gs1(self::body($upcE)));
        }

        return $upcA;
    }

    /**
     * The UPC-E of a UPC-A, or null when its zeros do not fall where a UPC-E can suppress them.
     *
     * @throws InvalidBarcode when the text is not twelve digits or its check digit is wrong
     */
    public static function compress(string $upcA): ?string
    {
        if (1 !== preg_match('/^\d{12}$/D', $upcA)) {
            throw InvalidBarcode::of('UPC-A', 'twelve digits', $upcA);
        }

        if (!CheckDigit::isValidGs1($upcA)) {
            throw InvalidBarcode::checkDigit('UPC-A', $upcA, (string) CheckDigit::gs1(substr($upcA, 0, 11)));
        }

        if ('0' !== $upcA[0] && '1' !== $upcA[0]) {
            return null;
        }

        // The manufacturer and the product are five digits each: a pattern of five characters matches them whole.
        $m = substr($upcA, 1, 5);
        $p = substr($upcA, 6, 5);
        $six = match (true) {
            1 === preg_match('/\d\d[012]00/', $m) && 1 === preg_match('/00\d{3}/', $p) => $m[0].$m[1].substr($p, 2).$m[2],
            1 === preg_match('/\d\d[3-9]00/', $m) && 1 === preg_match('/000\d\d/', $p) => substr($m, 0, 3).substr($p, 3).'3',
            1 === preg_match('/\d{3}[1-9]0/', $m) && 1 === preg_match('/0000\d/', $p) => substr($m, 0, 4).$p[4].'4',
            1 === preg_match('/\d{4}[1-9]/', $m) && 1 === preg_match('/0000[5-9]/', $p) => $m.$p[4],
            default => null,
        };

        return null === $six ? null : $upcA[0].$six.$upcA[11];
    }

    /**
     * The eleven first digits of the UPC-A of a UPC-E.
     */
    private static function body(string $upcE): string
    {
        $d = substr($upcE, 1);

        return $upcE[0].match ($d[5]) {
            '0', '1', '2' => $d[0].$d[1].$d[5].'0000'.$d[2].$d[3].$d[4],
            '3' => $d[0].$d[1].$d[2].'00000'.$d[3].$d[4],
            '4' => $d[0].$d[1].$d[2].$d[3].'00000'.$d[4],
            default => $d[0].$d[1].$d[2].$d[3].$d[4].'0000'.$d[5],
        };
    }
}
