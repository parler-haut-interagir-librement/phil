<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Reporting;

use DateInterval;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Exception\InvalidQuery;

/**
 * The days of Search Console a period of a dashboard covers, by their dates: from the date of its start to the date of
 * its last second, each read in the period's own time zone. Search Console counts its days on the Pacific coast; a
 * dashboard's 1st of December is Search Console's 1st of December, not the evening of the 30th of November.
 */
final class SearchConsoleDays
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidQuery never, a period ending after it starts
     */
    public static function of(Period $period): DateRange
    {
        return DateRange::of($period->start->format('Y-m-d'), $period->end->sub(new DateInterval('PT1S'))->format('Y-m-d'));
    }
}
