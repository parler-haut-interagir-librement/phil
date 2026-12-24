<?php

declare(strict_types=1);

namespace Phil\CalendarSync\ICalendar;

use DateTimeImmutable;
use Phil\CalendarSync\BusyPeriod;
use Phil\CalendarSync\SyncWindow;

/**
 * The periods found, those that overlap the window, within the budget of the answer.
 *
 * @internal
 */
final class Periods
{
    /** @var list<BusyPeriod> */
    private array $periods = [];

    public function __construct(
        public readonly SyncWindow $window,
        private readonly PeriodBudget $budget,
    ) {
    }

    public function add(DateTimeImmutable $start, DateTimeImmutable $end, bool $tentative): void
    {
        if ($end <= $start || $end <= $this->window->from || $start >= $this->window->to) {
            return;
        }

        $this->budget->spend();
        $this->periods[] = new BusyPeriod($start, $end, $tentative);
    }

    /**
     * @return list<BusyPeriod>
     */
    public function all(): array
    {
        return $this->periods;
    }
}
