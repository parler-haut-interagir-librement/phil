<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application\View;

use DateTimeImmutable;
use Phil\EditorialCalendar\EditorialCalendar;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendar\Review\Issue;
use Phil\EditorialCalendar\View\Day;
use Phil\EditorialCalendar\View\Entry;
use Phil\EditorialCalendar\View\EntryKind;
use Phil\EditorialCalendar\View\Period;
use Phil\EditorialCalendarBundle\Application\CalendarQuery;

/**
 * A period of the calendar.
 */
final readonly class CalendarPage
{
    /**
     * @param list<Issue>        $issues    the conflicts and the gaps of the period, whatever the filter
     * @param array<string, int> $revisions the revision of each item, by identifier
     * @param int                $unplaced  how many items have no moment
     * @param int                $batches   how many batches are still to publish
     */
    public function __construct(
        public CalendarQuery $query,
        public CalendarQuery $previous,
        public CalendarQuery $next,
        public CalendarQuery $today,
        public Period $period,
        public EditorialCalendar $calendar,
        public array $issues,
        public array $revisions,
        public bool $truncated,
        public int $unplaced,
        public int $batches,
        public DateTimeImmutable $now,
        public string $zone,
        private int $firstDay,
    ) {
    }

    /**
     * The column of the first day in a grid of seven, from 1.
     */
    public function firstColumn(): int
    {
        return ((int) $this->period->from->setTimezone($this->query->date->getTimezone())->format('N') - $this->firstDay + 7) % 7 + 1;
    }

    public function isToday(Day $day): bool
    {
        return $this->now >= $day->from && $this->now < $day->to;
    }

    /**
     * Whether an item or a batch should be out and is not.
     */
    public function isLate(Entry $entry): bool
    {
        return EntryKind::Transition !== $entry->kind && $entry->at < $this->now && array_any($entry->items, static fn (PlannedItem $item): bool => $item->state->isPending());
    }
}
