<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Support;

use Phil\Barcode\Encoding\Code128Encoder;
use RuntimeException;

/**
 * A reader of modules for the tests, written apart from the encoders: it splits the modules into runs, reads the
 * symbols of a Code 128 and follows its code sets, checks the check symbol, and reads the digits of an EAN/UPC by its
 * own tables of the three sets. Only the widths of the Code 128 symbols are shared with the encoder.
 */
final class Decoder
{
    private const array L = ['3211', '2221', '2122', '1411', '1132', '1231', '1114', '1312', '1213', '3112'];

    /**
     * The text of a Code 128, FNC1 written as the group separator, and the number of its symbols.
     *
     * @return array{string, int}
     */
    public static function code128(string $modules): array
    {
        $symbols = self::symbols($modules);

        return [self::text($symbols), \count($symbols) + 2];
    }

    /**
     * The symbols of a Code 128, its check symbol checked and taken off with the stop symbol.
     *
     * @return non-empty-list<int>
     */
    private static function symbols(string $modules): array
    {
        $runs = self::runs($modules);
        $patterns = array_flip(Code128Encoder::PATTERNS);
        $symbols = [];

        for ($i = 0; $i + 6 <= \count($runs); $i += 6) {
            $width = implode('', \array_slice($runs, $i, 6));

            if ('233111' === $width && 7 === \count($runs) - $i) {
                $symbols[] = 106;

                break;
            }

            $symbols[] = $patterns[$width] ?? throw new RuntimeException('No Code 128 symbol is '.$width.'.');
        }

        if ([] === $symbols || 106 !== array_pop($symbols) || 2 !== end($runs)) {
            throw new RuntimeException('The code does not end with the stop symbol.');
        }

        $check = array_pop($symbols);

        if ([] === $symbols || $check !== self::check($symbols)) {
            throw new RuntimeException('The check symbol does not match.');
        }

        return $symbols;
    }

    /**
     * @param non-empty-list<int> $symbols
     */
    private static function check(array $symbols): int
    {
        $sum = $symbols[0];

        foreach ($symbols as $position => $symbol) {
            $sum += $position * $symbol;
        }

        return $sum % 103;
    }

    /**
     * The characters of the symbols, the code sets followed from the start symbol.
     *
     * @param non-empty-list<int> $symbols
     */
    private static function text(array $symbols): string
    {
        $set = match ($symbols[0]) {
            103 => 'A',
            104 => 'B',
            105 => 'C',
            default => throw new RuntimeException('The code does not start with a start symbol.'),
        };
        $text = '';
        $shift = false;

        foreach (\array_slice($symbols, 1) as $value) {
            $current = $shift ? ('A' === $set ? 'B' : 'A') : $set;
            $shift = false;

            if (102 === $value) {
                $text .= "\x1D";
            } elseif ('C' === $current && $value < 100) {
                $text .= \sprintf('%02d', $value);
            } elseif (98 === $value) {
                $shift = true;
            } elseif ($value >= 99 && $value <= 101) {
                $set = [99 => 'C', 100 => 'B', 101 => 'A'][$value];
            } else {
                $text .= \sprintf('%c', 'A' === $current && $value >= 64 ? $value - 64 : $value + 32);
            }
        }

        return $text;
    }

    /**
     * The thirteen digits of the 95 modules of an EAN-13; a UPC-A reads with a zero first.
     */
    public static function ean13(string $modules): string
    {
        if (95 !== \strlen($modules) || !str_starts_with($modules, '101') || '01010' !== substr($modules, 45, 5) || '101' !== substr($modules, 92)) {
            throw new RuntimeException('The modules are no EAN-13.');
        }

        $parity = '';
        $digits = '';

        foreach (str_split(substr($modules, 3, 42), 7) as $digit) {
            [$value, $set] = self::digit($digit, true);
            $digits .= $value;
            $parity .= $set;
        }

        foreach (str_split(substr($modules, 50, 42), 7) as $digit) {
            $digits .= self::digit($digit, false)[0];
        }

        $first = array_search($parity, ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'], true);

        if (false === $first) {
            throw new RuntimeException('No first digit gives the sets '.$parity.'.');
        }

        return $first.$digits;
    }

    /**
     * The eight digits of the 67 modules of an EAN-8.
     */
    public static function ean8(string $modules): string
    {
        if (67 !== \strlen($modules) || '01010' !== substr($modules, 31, 5)) {
            throw new RuntimeException('The modules are no EAN-8.');
        }

        $digits = '';

        foreach (str_split(substr($modules, 3, 28), 7) as $digit) {
            $digits .= self::digit($digit, true)[0];
        }

        foreach (str_split(substr($modules, 36, 28), 7) as $digit) {
            $digits .= self::digit($digit, false)[0];
        }

        return $digits;
    }

    /**
     * The six digits of a UPC-E and the sets they are written in.
     *
     * @return array{string, string}
     */
    public static function upcE(string $modules): array
    {
        if (51 !== \strlen($modules) || '010101' !== substr($modules, 45)) {
            throw new RuntimeException('The modules are no UPC-E.');
        }

        $digits = '';
        $sets = '';

        foreach (str_split(substr($modules, 3, 42), 7) as $digit) {
            [$value, $set] = self::digit($digit, true);
            $digits .= $value;
            $sets .= $set;
        }

        return [$digits, $sets];
    }

    /**
     * A digit and its set, by the widths of its two spaces and two bars.
     *
     * @return array{int, string}
     */
    private static function digit(string $modules, bool $left): array
    {
        $runs = implode('', self::runs($modules, $left ? '0' : '1'));
        $value = array_search($runs, self::L, true);

        if (false !== $value) {
            return [$value, $left ? 'L' : 'R'];
        }

        $value = array_search(strrev($runs), self::L, true);

        if (false === $value || !$left) {
            throw new RuntimeException('No digit is written '.$modules.'.');
        }

        return [$value, 'G'];
    }

    /**
     * The widths of the runs, the first of the colour given.
     *
     * @return list<int>
     */
    private static function runs(string $modules, string $first = '1'): array
    {
        if ('' === $modules || $first !== $modules[0]) {
            throw new RuntimeException('The modules do not start with a '.('1' === $first ? 'bar' : 'space').'.');
        }

        preg_match_all('/0+|1+/', $modules, $runs);

        return array_map(\strlen(...), $runs[0]);
    }
}
