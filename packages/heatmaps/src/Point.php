<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;

/**
 * Where a click landed, as fractions of the page: `x` of its layout width, `y` of its document height, both from 0 to
 * 1 inclusive. A fraction, not pixels, so that the clicks of every window width of a device class fall on one map.
 */
final readonly class Point
{
    private function __construct(
        public float $x,
        public float $y,
    ) {
    }

    public static function of(float $x, float $y): self
    {
        if (!self::isFraction($x) || !self::isFraction($y)) {
            throw InvalidHeatmapValue::because(\sprintf('A point is two fractions from 0 to 1; (%F, %F) was given.', $x, $y));
        }

        return new self($x, $y);
    }

    public static function isFraction(float $value): bool
    {
        return $value >= 0.0 && $value <= 1.0;
    }
}
