<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Reading;

use Phil\Heatmaps\Grid\GridCell;

final readonly class ShownCell
{
    public function __construct(
        public GridCell $cell,
        public int $pageViews,
    ) {
    }
}
