<?php

declare(strict_types=1);

namespace Phil\Bench;

/**
 * The Mann-Whitney test: whether two series of timings come from the same distribution. It compares their ranks, and
 * assumes nothing of their shape: timings are not normal, a slow process stretches them on one side only.
 */
final class MannWhitney
{
    /**
     * The probability of ranks at least this far apart if nothing had changed. It is exact, ties included: every way to
     * share the ranks between the two series is counted.
     *
     * @param non-empty-list<int|float> $first
     * @param non-empty-list<int|float> $second
     */
    public static function pValue(array $first, array $second): float
    {
        $all = [...$first, ...$second];
        $size = \count($first);
        // Twice the ranks: the mean rank of ties may end with a half, and the sums stay integers.
        $ranks = array_map(static fn (int|float $value): int => self::doubledRank($value, $all), $all);
        $sums = self::sums($ranks, $size);
        $expected = $size * (\count($all) + 1);
        $distance = abs(array_sum(\array_slice($ranks, 0, $size)) - $expected);
        $asFar = array_filter($sums, static fn (int $sum): bool => abs($sum - $expected) >= $distance, \ARRAY_FILTER_USE_KEY);

        return array_sum($asFar) / array_sum($sums);
    }

    /**
     * The lowest probability two series of these sizes can reach, when all the times of one are above those of the other.
     *
     * @param positive-int $first
     * @param positive-int $second
     */
    public static function lowestPValue(int $first, int $second): float
    {
        return self::pValue(range(1, $first), range($first + 1, $first + $second));
    }

    /**
     * @param non-empty-list<int|float> $all
     */
    private static function doubledRank(int|float $value, array $all): int
    {
        $below = \count(array_filter($all, static fn (int|float $other): bool => $other < $value));
        $equal = \count(array_filter($all, static fn (int|float $other): bool => $other === $value));

        return 2 * $below + $equal + 1;
    }

    /**
     * How many choices of that many ranks give each sum.
     *
     * @param list<int> $ranks
     *
     * @return array<int, float>
     */
    private static function sums(array $ranks, int $size): array
    {
        $ways = [[0 => 1.0]];

        foreach ($ranks as $rank) {
            // The loop reads the choices made before this rank, while it adds those that hold it: a rank is chosen once.
            foreach ($ways as $chosen => $sums) {
                foreach ($sums as $sum => $count) {
                    $ways[$chosen + 1][$sum + $rank] = ($ways[$chosen + 1][$sum + $rank] ?? 0.0) + $count;
                }
            }
        }

        return $ways[$size];
    }
}
