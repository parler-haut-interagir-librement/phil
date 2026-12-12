<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;

/**
 * How far down a page view read, in bands of 5 %: the only form of a scroll position the store holds.
 *
 * Band 0 is the top of the page, band 20 its very bottom; a depth falls in the band it has fully reached.
 */
final readonly class ScrollBand
{
    public const int DEEPEST = 20;

    public const int PERCENT_PER_BAND = 100 / self::DEEPEST;

    private function __construct(
        public int $index,
    ) {
    }

    public static function ofDepth(float $depth): self
    {
        if (!Point::isFraction($depth)) {
            throw InvalidHeatmapValue::because(\sprintf('A scroll depth is a fraction from 0 to 1; %F was given.', $depth));
        }

        return new self((int) floor($depth * self::DEEPEST));
    }

    public static function at(int $index): self
    {
        if ($index < 0 || $index > self::DEEPEST) {
            throw InvalidHeatmapValue::because(\sprintf('A scroll band is from 0 to %d; %d was given.', self::DEEPEST, $index));
        }

        return new self($index);
    }

    public function percent(): int
    {
        return $this->index * self::PERCENT_PER_BAND;
    }
}
