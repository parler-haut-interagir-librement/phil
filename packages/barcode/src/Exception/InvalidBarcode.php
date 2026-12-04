<?php

declare(strict_types=1);

namespace Phil\Barcode\Exception;

use InvalidArgumentException;

/**
 * A code that cannot be read or drawn: digits of the wrong length, a check digit that does not match, a character
 * the symbology cannot hold, a GS1 element out of its format. The message quotes at most 64 characters of the input,
 * control characters escaped.
 */
final class InvalidBarcode extends InvalidArgumentException implements BarcodeException
{
    public static function of(string $what, string $expected, string $given): self
    {
        return new self(\sprintf('The %s must be %s; got %s.', $what, $expected, self::quote($given)));
    }

    public static function checkDigit(string $what, string $given, string $expected): self
    {
        return new self(\sprintf('The check digit of the %s %s is wrong: %s was expected.', $what, self::quote($given), $expected));
    }

    /**
     * The input between quotes, cut at 64 characters, its control characters written `\xNN`.
     */
    public static function quote(string $given): string
    {
        $cut = \strlen($given) > 64 ? substr($given, 0, 64).'…' : $given;

        return '"'.preg_replace_callback('/[\x00-\x1F\x7F]/', static fn (array $c): string => \sprintf('\x%02X', \ord($c[0])), $cut).'"';
    }
}
