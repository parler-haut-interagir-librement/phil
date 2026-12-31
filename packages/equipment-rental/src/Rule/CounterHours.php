<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Rule;

use DateTimeZone;
use Override;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Contract\Rule;
use Phil\Reservation\Interval;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;

/**
 * A rental starts and ends while the counter is open, and runs through the nights and the days it is closed. It may
 * start at the opening and end at the closing.
 */
final readonly class CounterHours implements Rule
{
    public function __construct(
        public Availability $hours,
    ) {
    }

    #[Override]
    public function check(BookingRequest $request, DateTimeZone $timezone): ?Violation
    {
        $from = $request->interval->from;
        $until = $request->interval->until;

        return $this->open($from, $from + 1, $timezone) && $this->open($until - 1, $until, $timezone)
            ? null
            : new Violation(ViolationCode::Unavailable);
    }

    private function open(int $from, int $until, DateTimeZone $timezone): bool
    {
        $moment = Interval::ofTimestamps($from, $until, $timezone);

        return array_any($this->hours->windows($moment), static fn (Interval $window): bool => $window->covers($moment));
    }
}
