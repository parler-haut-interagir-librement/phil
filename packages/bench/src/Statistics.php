<?php

declare(strict_types=1);

namespace Phil\Bench;

/**
 * What a series of timings says: its mean, its spread and its mode.
 */
final class Statistics
{
    /** Enough steps for the mode to be within a thousandth of the range of the values. */
    private const int STEPS = 512;

    /**
     * @param non-empty-list<float> $values
     */
    public static function mean(array $values): float
    {
        return array_sum($values) / \count($values);
    }

    /**
     * The standard deviation of the values, in percent of their mean.
     *
     * @param non-empty-list<float> $values
     */
    public static function relativeDeviation(array $values): float
    {
        $mean = self::mean($values);

        return 0.0 === $mean ? 0.0 : 100 * sqrt(self::squaredDeviations($values, $mean) / \count($values)) / $mean;
    }

    /**
     * The value around which the others are the densest: a process slowed down by the machine moves the mean, and hardly
     * moves the mode. The density is estimated with Gaussian kernels, whose bandwidth follows Scott's rule.
     *
     * @param non-empty-list<float> $values
     */
    public static function mode(array $values): float
    {
        $mean = self::mean($values);
        $low = min($values);
        $range = max($values) - $low;

        if (0.0 === $range) {
            return $low;
        }

        $count = \count($values);
        $bandwidth = sqrt(self::squaredDeviations($values, $mean) / ($count - 1)) * $count ** -0.2;
        $points = array_map(static fn (int $step): float => $low + $range * $step / (self::STEPS - 1), range(0, self::STEPS - 1));
        $densities = array_map(static fn (float $point): float => self::density($values, $point, $bandwidth), $points);
        $modes = array_intersect_key($points, array_flip(array_keys($densities, max($densities), true)));

        return array_sum($modes) / \count($modes);
    }

    /**
     * @param non-empty-list<float> $values
     */
    private static function density(array $values, float $point, float $bandwidth): float
    {
        return array_sum(array_map(static fn (float $value): float => exp(-((($value - $point) / $bandwidth) ** 2) / 2), $values));
    }

    /**
     * @param non-empty-list<float> $values
     */
    private static function squaredDeviations(array $values, float $mean): float
    {
        return array_sum(array_map(static fn (float $value): float => ($value - $mean) ** 2, $values));
    }
}
