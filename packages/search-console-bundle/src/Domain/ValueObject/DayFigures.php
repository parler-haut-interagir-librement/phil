<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\ValueObject;

use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Row;
use Phil\SearchConsoleBundle\Domain\Exception\InvalidSettings;

/**
 * The totals of one day of a property, for one type of search, as Google counts them in the time of the Pacific coast:
 * clicks, impressions, click rate and average position. A provisional day is one Google has not closed yet; the next
 * copy replaces it.
 *
 * A day without impressions has no row in Google's answer: it is kept with zeros, so that the copy knows it read it.
 */
final readonly class DayFigures
{
    /**
     * @throws InvalidSettings when the day is not one, or a count is below zero
     */
    public function __construct(
        public string $day,
        public int $clicks,
        public int $impressions,
        public float $ctr,
        public float $position,
        public bool $provisional = false,
    ) {
        try {
            DateRange::day($day);
        } catch (InvalidQuery $invalidQuery) {
            throw new InvalidSettings($invalidQuery->getMessage(), previous: $invalidQuery);
        }

        if ($clicks < 0 || $impressions < 0) {
            throw new InvalidSettings('Clicks and impressions are counted from zero.');
        }
    }

    /**
     * The totals a row of a report grouped by day gives.
     */
    public static function of(string $day, Row $row, bool $provisional): self
    {
        return new self($day, $row->clicks, $row->impressions, $row->ctr, $row->position, $provisional || $row->provisional);
    }

    /**
     * A day Google gave no row for: no impression.
     */
    public static function empty(string $day, bool $provisional): self
    {
        return new self($day, 0, 0, 0.0, 0.0, $provisional);
    }
}
