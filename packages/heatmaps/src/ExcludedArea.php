<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;

/**
 * A part of a page where no click is ever counted: a form, an account menu, any area whose clicks would tell what a
 * visitor typed or who they are. Its edges are excluded too, so that a click on the border is dropped.
 */
final readonly class ExcludedArea
{
    private function __construct(
        public Point $from,
        public Point $to,
    ) {
    }

    /**
     * @param Point $from the top left corner
     * @param Point $to   the bottom right corner
     */
    public static function between(Point $from, Point $to): self
    {
        if ($from->x >= $to->x || $from->y >= $to->y) {
            throw InvalidHeatmapValue::because('An excluded area runs from its top left corner to its bottom right corner.');
        }

        return new self($from, $to);
    }

    public function contains(Point $point): bool
    {
        return $point->x >= $this->from->x && $point->x <= $this->to->x
            && $point->y >= $this->from->y && $point->y <= $this->to->y;
    }
}
