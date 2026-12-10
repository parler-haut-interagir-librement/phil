<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\ValueObject;

use DateTimeInterface;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Exception\InvalidSettings;

/**
 * What the daily copy reads of one property: its name in the configuration, the property, the types of search, the
 * dimensions of the detailed rows beside the day, how many days the first copy reads back, and how many detailed rows
 * a copy keeps at most.
 */
final readonly class PropertySettings
{
    /** A name of the configuration: lowercase letters, digits and underscores, as a service id holds it. */
    public const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** The days the first copy reads back at most: Google keeps sixteen months, a little more than 480 days. */
    public const int MAX_INITIAL_DAYS = 480;

    /** The detailed rows a copy keeps at most. */
    public const int MAX_ROWS = 1_000_000;

    /**
     * @param list<SearchType> $types      one or more, each once
     * @param list<Dimension>  $dimensions each once, neither the date, always there, nor the hour
     *
     * @throws InvalidSettings when a value is out of bounds
     */
    public function __construct(
        public string $name,
        public Property $property,
        public array $types = [SearchType::Web],
        public array $dimensions = [Dimension::Query, Dimension::Page],
        public int $initialDays = 30,
        public int $maxRows = 50_000,
    ) {
        if (1 !== preg_match(self::NAME, $name)) {
            throw new InvalidSettings(\sprintf('A property name is 1 to 64 lowercase letters, digits or underscores, starting with a letter: "%s" is not one.', mb_substr($name, 0, 64)));
        }

        if ([] === $types || \count(array_unique(array_map(static fn (SearchType $type): string => $type->value, $types))) !== \count($types)) {
            throw new InvalidSettings('A property is copied for one type of search or more, each once.');
        }

        if (\count(array_unique(array_map(static fn (Dimension $dimension): string => $dimension->value, $dimensions))) !== \count($dimensions)) {
            throw new InvalidSettings('A dimension of the detailed rows comes once.');
        }

        if (\in_array(Dimension::Date, $dimensions, true) || \in_array(Dimension::Hour, $dimensions, true)) {
            throw new InvalidSettings('The detailed rows are grouped by day already, and never by hour.');
        }

        if ($initialDays < 1 || $initialDays > self::MAX_INITIAL_DAYS) {
            throw new InvalidSettings(\sprintf('The first copy reads 1 to %d days back, %d asked.', self::MAX_INITIAL_DAYS, $initialDays));
        }

        if ($maxRows < 1 || $maxRows > self::MAX_ROWS) {
            throw new InvalidSettings(\sprintf('A copy keeps 1 to %d detailed rows, %d asked.', self::MAX_ROWS, $maxRows));
        }
    }

    /**
     * The settings as the configuration writes them.
     *
     * @param list<string> $types      values of SearchType
     * @param list<string> $dimensions values of Dimension
     *
     * @throws InvalidSettings when a value is not one
     */
    public static function of(string $name, string $siteUrl, array $types, array $dimensions, int $initialDays, int $maxRows): self
    {
        try {
            $property = Property::of($siteUrl);
        } catch (InvalidQuery $invalidQuery) {
            throw new InvalidSettings($invalidQuery->getMessage(), previous: $invalidQuery);
        }

        $readTypes = [];

        foreach ($types as $type) {
            $readTypes[] = SearchType::tryFrom($type) ?? throw new InvalidSettings(\sprintf('"%s" is not a type of search.', mb_substr($type, 0, 40)));
        }

        $readDimensions = [];

        foreach ($dimensions as $dimension) {
            $readDimensions[] = Dimension::tryFrom($dimension) ?? throw new InvalidSettings(\sprintf('"%s" is not a dimension.', mb_substr($dimension, 0, 40)));
        }

        return new self($name, $property, $readTypes, $readDimensions, $initialDays, $maxRows);
    }

    /**
     * The type the widgets show: the web search when it is copied, the first type otherwise.
     */
    public function mainType(): SearchType
    {
        return \in_array(SearchType::Web, $this->types, true) ? SearchType::Web : $this->types[0];
    }

    /**
     * The range of the first copy, ending on the day before `$now`, Search Console's day.
     */
    public function initialRange(DateTimeInterface $now): DateRange
    {
        return DateRange::lastDays($this->initialDays, $now);
    }
}
