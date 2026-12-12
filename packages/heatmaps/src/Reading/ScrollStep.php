<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Reading;

final readonly class ScrollStep
{
    /**
     * @param int $percent   how far down the page, from 0 to 100
     * @param int $pageViews the page views that read at least that far
     */
    public function __construct(
        public int $percent,
        public int $pageViews,
    ) {
    }
}
