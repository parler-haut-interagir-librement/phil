<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain;

use Phil\SearchConsoleBundle\Domain\ValueObject\Totals;

/**
 * One of the four figures of Search Console, as a widget shows it.
 */
enum Measure: string
{
    case Clicks = 'clicks';
    case Impressions = 'impressions';
    case Ctr = 'ctr';
    case Position = 'position';

    /**
     * The name a widget shows when its configuration gives none.
     */
    public function title(): string
    {
        return match ($this) {
            self::Clicks => 'Clicks',
            self::Impressions => 'Impressions',
            self::Ctr => 'Click rate',
            self::Position => 'Average position',
        };
    }

    /**
     * The figure among the totals.
     */
    public function of(Totals $totals): float
    {
        return match ($this) {
            self::Clicks => $totals->clicks,
            self::Impressions => $totals->impressions,
            self::Ctr => $totals->ctr,
            self::Position => $totals->position,
        };
    }
}
