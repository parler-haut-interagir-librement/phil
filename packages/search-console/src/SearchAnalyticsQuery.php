<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use Phil\SearchConsole\Exception\InvalidQuery;

/**
 * What a search analytics report asks for: the days, the dimensions the rows are grouped by, the type of search, the
 * filters, how results are counted, which days, and the page of rows. Google gives 25,000 rows a page at most, and
 * about 50,000 rows a day for a property and a type of search, the rarest queries left out for privacy; the package
 * does not try to rebuild them.
 */
final readonly class SearchAnalyticsQuery
{
    public const int MAX_ROWS = 25_000;

    public const int MAX_FILTERS = 20;

    /** @var list<Dimension> */
    public array $dimensions;

    /** @var list<Filter> */
    public array $filters;

    /**
     * @param list<Dimension> $dimensions in the order of each row's keys, each once
     * @param list<Filter>    $filters    all of which must hold
     *
     * @throws InvalidQuery when a dimension comes twice, the filters are too many, the hour is asked for without the
     *                      hourly data state, or the page is out of bounds
     */
    public function __construct(
        public DateRange $range,
        array $dimensions = [],
        public SearchType $type = SearchType::Web,
        array $filters = [],
        public Aggregation $aggregation = Aggregation::Auto,
        public DataState $dataState = DataState::Final,
        public int $rowLimit = 1000,
        public int $startRow = 0,
    ) {
        if (\count(array_unique(array_map(static fn (Dimension $dimension): string => $dimension->value, $dimensions))) !== \count($dimensions)) {
            throw new InvalidQuery('A dimension groups the rows once.');
        }

        if (\count($filters) > self::MAX_FILTERS) {
            throw new InvalidQuery(\sprintf('A query holds %d filters at most.', self::MAX_FILTERS));
        }

        if (\in_array(Dimension::Hour, $dimensions, true) && DataState::HourlyAll !== $dataState) {
            throw new InvalidQuery('The hour dimension needs the hourly_all data state.');
        }

        if ($rowLimit < 1 || $rowLimit > self::MAX_ROWS) {
            throw new InvalidQuery(\sprintf('A page holds 1 to %d rows, %d asked.', self::MAX_ROWS, $rowLimit));
        }

        if ($startRow < 0) {
            throw new InvalidQuery(\sprintf('The first row of a page is 0 or more, %d given.', $startRow));
        }

        $this->dimensions = $dimensions;
        $this->filters = $filters;
    }

    /**
     * The same query from another row: the next page.
     */
    public function startingAt(int $startRow): self
    {
        return new self($this->range, $this->dimensions, $this->type, $this->filters, $this->aggregation, $this->dataState, $this->rowLimit, $startRow);
    }

    /**
     * The body of the API's `searchAnalytics.query`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $body = [
            'startDate' => $this->range->start,
            'endDate' => $this->range->end,
            'dimensions' => array_map(static fn (Dimension $dimension): string => $dimension->value, $this->dimensions),
            'type' => $this->type->value,
            'aggregationType' => $this->aggregation->value,
            'dataState' => $this->dataState->value,
            'rowLimit' => $this->rowLimit,
            'startRow' => $this->startRow,
        ];

        if ([] !== $this->filters) {
            $body['dimensionFilterGroups'] = [['groupType' => 'and', 'filters' => array_map(static fn (Filter $filter): array => $filter->toArray(), $this->filters)]];
        }

        return $body;
    }
}
