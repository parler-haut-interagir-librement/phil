<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * Short ticket codes a visitor reads on a screen, types on a phone or scans from a QR code, to follow their place
 * without an account: ten characters of the Crockford base 32 alphabet, 50 random bits, which nobody guesses from
 * the codes around it. A code is a valid ticket identifier.
 */
final class TicketCode
{
    public const int LENGTH = 10;

    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private function __construct()
    {
    }

    /**
     * A new code, from the system's secure random source.
     */
    public static function generate(): string
    {
        $code = '';

        foreach (str_split(random_bytes(self::LENGTH)) as $byte) {
            $code .= self::ALPHABET[\ord($byte[0]) & 31];
        }

        return $code;
    }

    /**
     * The code a visitor typed, as generated: dashes and spaces dropped, in capitals, `O` read as `0`, `I` and `L` as
     * `1`; null when it is not a code.
     */
    public static function normalize(string $input): ?string
    {
        if (\strlen($input) > 32) {
            return null;
        }

        $code = strtr(strtoupper(str_replace(['-', ' '], '', $input)), 'OIL', '011');

        if (self::LENGTH !== \strlen($code) || \strlen($code) !== strspn($code, self::ALPHABET)) {
            return null;
        }

        return $code;
    }

    /**
     * A code in two groups of five, easier to read aloud: `7KQ2M-XW9PD`.
     */
    public static function format(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }
}
