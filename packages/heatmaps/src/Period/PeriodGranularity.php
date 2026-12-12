<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Period;

/**
 * How long the counts of one map gather. A site uses one granularity only: a week read beside the days or the
 * overlapping weeks it is made of would give away, by difference, the small counts each one hides.
 */
enum PeriodGranularity: string
{
    case IsoWeek = 'iso-week';
    case Month = 'month';
}
