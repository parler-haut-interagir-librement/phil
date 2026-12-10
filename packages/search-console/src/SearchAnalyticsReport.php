<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Exception\UnreadableAnswer;

/**
 * One page of a search analytics report: its rows, how Google counted them, and the first day, or hour, whose figures
 * are not final yet. A query of the final data state has neither; one of the `all` states marks provisional each row
 * of a day from that one, and each row of a query without a date when its range reaches it.
 */
final readonly class SearchAnalyticsReport
{
    /**
     * @param list<Row> $rows
     */
    public function __construct(
        public SearchAnalyticsQuery $query,
        public array $rows,
        public ?string $aggregation = null,
        public ?string $firstIncompleteDate = null,
        public ?DateTimeImmutable $firstIncompleteHour = null,
    ) {
    }

    /**
     * @throws UnreadableAnswer when a field is missing or of the wrong type, or a row's keys do not match the query
     */
    public static function read(Answer $answer, SearchAnalyticsQuery $query): self
    {
        $metadata = $answer->object('metadata');
        $firstDate = $metadata->optionalString('firstIncompleteDate');
        $firstHour = $metadata->optionalInstant('firstIncompleteHour');

        if (null !== $firstDate) {
            try {
                DateRange::day($firstDate);
            } catch (InvalidQuery $invalid) {
                throw UnreadableAnswer::at($answer->endpoint, '"firstIncompleteDate" is not a day', $invalid);
            }
        }

        $provisionalFrom = $firstDate ?? $firstHour?->setTimezone(new DateTimeZone(DateRange::TIME_ZONE))->format('Y-m-d');
        $rows = [];

        foreach ($answer->objects('rows') as $row) {
            $keys = $row->strings('keys');

            if (\count($keys) !== \count($query->dimensions)) {
                throw UnreadableAnswer::at($answer->endpoint, \sprintf('a row has %d keys for %d dimensions', \count($keys), \count($query->dimensions)));
            }

            $named = array_combine(array_map(static fn (Dimension $dimension): string => $dimension->value, $query->dimensions), $keys);
            $rows[] = new Row($named, $row->count('clicks'), $row->count('impressions'), $row->number('ctr'), $row->number('position'), self::provisional($named, $query, $provisionalFrom, $firstHour));
        }

        return new self($query, $rows, $answer->optionalString('responseAggregationType'), $firstDate, $firstHour);
    }

    /**
     * Whether every figure of the page is final.
     */
    public function isFinal(): bool
    {
        return null === $this->firstIncompleteDate && !$this->firstIncompleteHour instanceof DateTimeImmutable;
    }

    /**
     * Whether a next page may hold rows: this one is full.
     */
    public function hasMore(): bool
    {
        return \count($this->rows) === $this->query->rowLimit;
    }

    /**
     * @param array<string, string> $keys
     */
    private static function provisional(array $keys, SearchAnalyticsQuery $query, ?string $from, ?DateTimeImmutable $firstHour): bool
    {
        if (null === $from) {
            return false;
        }

        $hour = $keys[Dimension::Hour->value] ?? null;

        if (null !== $hour) {
            if (!$firstHour instanceof DateTimeImmutable) {
                // An hour, written in RFC 3339, starts with its day: as text, it comes after its day and before the next.
                return $hour >= $from;
            }

            $instant = date_create_immutable($hour);

            return false === $instant || $instant >= $firstHour;
        }

        return ($keys[Dimension::Date->value] ?? $query->range->end) >= $from;
    }
}
