<?php

declare(strict_types=1);

namespace Phil\Barcode\Encoding;

/**
 * The symbols of a Code 128, its code sets chosen for the fewest: each position is weighed in sets A, B and C from
 * the end of the data, so that a switch to C for a run of digits, a shift for a lone character of the other set,
 * or a switch are taken only where they save a symbol. The cost is linear in the data.
 *
 * @internal
 */
final class Code128Encoder
{
    /** FNC1 among the characters. */
    public const int FNC1 = -1;

    private const int A = 0;

    private const int B = 1;

    private const int C = 2;

    private const int INFINITE = \PHP_INT_MAX >> 2;

    /** The start symbol of each set, and the symbol that switches to it. */
    private const array START = [self::A => 103, self::B => 104, self::C => 105];

    private const array SWITCH = [self::A => 101, self::B => 100, self::C => 99];

    private const int SHIFT = 98;

    private const int STOP = 106;

    /**
     * The widths of the bars and spaces of each symbol, bar first: six of them, eleven modules, and seven for the
     * stop symbol with its final bar.
     */
    public const array PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /**
     * The symbol values, start, check symbol and stop included, of characters from 0 to 127 and FNC1.
     *
     * @param non-empty-list<int> $characters
     *
     * @return list<int>
     */
    public static function symbols(array $characters): array
    {
        [$stay, $next] = self::plan($characters);
        $set = self::C;

        foreach ([self::B, self::A] as $candidate) {
            if ($stay[0][$candidate] < $stay[0][$set]) {
                $set = $candidate;
            }
        }

        $symbols = [self::START[$set]];
        $n = \count($characters);

        for ($i = 0; $i < $n;) {
            $target = $next[$i][$set];

            if ($target !== $set) {
                $symbols[] = self::SWITCH[$target];
                $set = $target;
            }

            $c = $characters[$i];

            if (self::C === $set) {
                $symbols[] = self::FNC1 === $c ? 102 : 10 * ($c - 48) + ($characters[$i + 1] ?? 48) - 48;
                $i += self::FNC1 === $c ? 1 : 2;

                continue;
            }

            $written = $set;

            // Staying in A or B, a character only the other holds is written after a shift.
            if (!self::fits($c, $set)) {
                $symbols[] = self::SHIFT;
                $written = self::A === $set ? self::B : self::A;
            }

            $symbols[] = self::value($c, $written);
            ++$i;
        }

        return [...$symbols, self::check($symbols), self::STOP];
    }

    /**
     * The modules of the symbols, `1` for a dark one.
     *
     * @param list<int> $symbols
     */
    public static function modules(array $symbols): string
    {
        static $table = null;

        $table ??= array_map(static function (string $pattern): string {
            $modules = '';

            foreach (str_split($pattern) as $k => $width) {
                $modules .= str_repeat(0 === $k % 2 ? '1' : '0', (int) $width);
            }

            return $modules;
        }, self::PATTERNS);

        return implode('', array_map(static fn (int $symbol): string => $table[$symbol], $symbols));
    }

    /**
     * For each position from the end, the fewest symbols that write the rest of the data from each set: `$stay` when
     * the position is written in the set itself — a shift included for a lone character of the other of A and B —,
     * and the set to switch to first, the set itself when staying is no dearer.
     *
     * @param non-empty-list<int> $characters
     *
     * @return array{array<int, array{int, int, int}>, array<int, array{0|1|2, 0|1|2, 0|1|2}>}
     */
    private static function plan(array $characters): array
    {
        $n = \count($characters);
        // A pair of digits is looked for only where a second character follows: nothing lies past the end.
        $cost = [$n => [0, 0, 0]];
        $stay = [];
        $next = [];

        for ($i = $n - 1; $i >= 0; --$i) {
            $c = $characters[$i];
            $after = $cost[$i + 1];
            $direct = [self::fits($c, self::A) ? 1 + $after[0] : self::INFINITE, self::fits($c, self::B) ? 1 + $after[1] : self::INFINITE];
            $shifted = [self::fits($c, self::B) ? 2 + $after[0] : self::INFINITE, self::fits($c, self::A) ? 2 + $after[1] : self::INFINITE];
            $inC = match (true) {
                self::FNC1 === $c => 1 + $after[2],
                self::isDigit($c) && self::isDigit($characters[$i + 1] ?? null) => 1 + $cost[$i + 2][2],
                default => self::INFINITE,
            };
            $stay[$i] = [min($direct[0], $shifted[0]), min($direct[1], $shifted[1]), $inC];
            [$cost[$i], $next[$i]] = self::switches($stay[$i]);
        }

        return [$stay, $next];
    }

    /**
     * From each set, the fewest symbols when switching first to the set that writes the position cheapest, C before
     * B before A on a tie, and that set; the set itself when staying is no dearer.
     *
     * @param array{int, int, int} $stay
     *
     * @return array{array{int, int, int}, array{0|1|2, 0|1|2, 0|1|2}}
     */
    private static function switches(array $stay): array
    {
        $cost = $stay;
        $next = [self::A, self::B, self::C];

        foreach ([self::A, self::B, self::C] as $set) {
            foreach ([self::C, self::B, self::A] as $target) {
                if ($target !== $set && 1 + $stay[$target] < $cost[$set]) {
                    $cost[$set] = 1 + $stay[$target];
                    $next[$set] = $target;
                }
            }
        }

        return [$cost, $next];
    }

    /**
     * The check symbol: the start symbol and each symbol times its position, modulo 103.
     *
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

    private static function fits(int $c, int $set): bool
    {
        return self::FNC1 === $c || (self::A === $set ? $c >= 0 && $c < 96 : $c >= 32 && $c < 128);
    }

    private static function value(int $c, int $set): int
    {
        return match (true) {
            self::FNC1 === $c => 102,
            self::A === $set && $c < 32 => $c + 64,
            default => $c - 32,
        };
    }

    private static function isDigit(?int $c): bool
    {
        return null !== $c && $c >= 48 && $c <= 57;
    }
}
