<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\Contract;

use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;

/**
 * Where the copied figures are kept, by the name of their property in the configuration and their type of search: the
 * totals of each day, and its detailed rows — by query and page, say — with their keys exactly as Google gave them.
 */
interface FigureStoreInterface
{
    /**
     * Replaces the totals and the detailed rows of one day, all at once: what the store held of that day is gone.
     *
     * @param list<Row> $rows the rows of the day, each with its keys by dimension, the date among them
     */
    public function replaceDay(string $property, SearchType $type, DayFigures $totals, array $rows): void;

    /**
     * The latest day held whose totals are final, where the next copy starts after; null when none is.
     */
    public function lastFinalDay(string $property, SearchType $type): ?string;

    /**
     * The totals held for the days of the range, in the order of the days; a day not copied has none.
     *
     * @return list<DayFigures>
     */
    public function days(string $property, SearchType $type, DateRange $range): array;

    /**
     * The detailed rows held for one day, the most clicked first.
     *
     * @return list<Row>
     */
    public function rows(string $property, SearchType $type, string $day): array;

    /**
     * Removes every figure of a property, every type of search: after its owner withdrew access, say.
     */
    public function forget(string $property): void;
}
