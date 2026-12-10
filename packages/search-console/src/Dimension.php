<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * What the rows of a search analytics report are grouped by, as the API names it. `hour` needs the `hourly_all` data
 * state; `date` and `hour` cannot be filtered.
 */
enum Dimension: string
{
    case Query = 'query';
    case Page = 'page';
    case Country = 'country';
    case Device = 'device';
    case SearchAppearance = 'searchAppearance';
    case Date = 'date';
    case Hour = 'hour';

    /**
     * Whether a filter may name the dimension: every one but the date and the hour, which the range bounds.
     */
    public function isFilterable(): bool
    {
        return self::Date !== $this && self::Hour !== $this;
    }
}
