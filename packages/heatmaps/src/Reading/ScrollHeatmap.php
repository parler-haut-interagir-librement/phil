<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Reading;

/**
 * A scroll map as it may be shown: from the top of the page down, how many page views read at least that far, at
 * depths chosen so that the page views stopping between two steps meet the threshold.
 */
final readonly class ScrollHeatmap
{
    /**
     * @param int|null         $pageViews the page views with a scroll depth, or `null` when under the threshold
     * @param list<ScrollStep> $steps     from 0 % down, the first always at 0 % with every page view
     */
    public function __construct(
        public ?int $pageViews,
        public array $steps,
    ) {
    }

    public function isWithheld(): bool
    {
        return null === $this->pageViews;
    }
}
