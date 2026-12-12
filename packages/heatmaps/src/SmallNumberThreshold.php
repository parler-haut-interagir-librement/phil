<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;

/**
 * The number of page views under which no count is ever shown on its own: a cell one or two page views reached
 * designates the people behind them on a small site. The value is the application's to choose, the same as the
 * threshold of its other aggregates; the library only refuses one that would hide nothing.
 */
final readonly class SmallNumberThreshold
{
    private function __construct(
        public int $value,
    ) {
    }

    public static function of(int $value): self
    {
        if ($value < 2) {
            throw InvalidHeatmapValue::because(\sprintf('A small-number threshold is at least 2, or it hides nothing; %d was given.', $value));
        }

        return new self($value);
    }

    public function isMetBy(int $pageViews): bool
    {
        return $pageViews >= $this->value;
    }
}
