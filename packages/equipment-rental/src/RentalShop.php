<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeZone;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Rule\CounterHours;
use Phil\Reservation\Availability\AlwaysAvailable;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Contract\Rule;
use Phil\Reservation\Interval;
use Phil\Reservation\Rule\MinimumNotice;

/**
 * How the application rents, whatever the equipment: its clock, the hours its counter is open, its rules, how long a
 * hold lasts, the starts it proposes and the days it bills.
 */
final readonly class RentalShop
{
    /** The longest rental, in days. */
    public const int MAX_DAYS = 366;

    /** @var list<Rule> the shop's own, after those every rental follows: not in the past, and at an open counter */
    public array $rules;

    /**
     * @param list<Rule> $rules
     * @param int        $holdMinutes how long a hold keeps its pieces: from 1 minute to a week
     * @param int        $step        the minutes between two starts proposed: 30 or more, a whole number of times in a day
     * @param DayCount   $dayCount    how the days billed are counted
     *
     * @throws InvalidRental when a length is out of bounds
     */
    public function __construct(
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
        public Availability $counterHours = new AlwaysAvailable(),
        array $rules = [],
        public int $holdMinutes = 30,
        public int $step = 60,
        public DayCount $dayCount = DayCount::Calendar,
    ) {
        if ($holdMinutes < 1 || $holdMinutes > 10_080) {
            throw InvalidRental::because(\sprintf('A hold lasts from 1 to 10080 minutes, not %d.', $holdMinutes));
        }

        if ($step < 30 || 0 !== 1440 % $step) {
            throw InvalidRental::because(\sprintf('The starts proposed are 30 minutes apart or more, a whole number of times in a day, not %d minutes.', $step));
        }

        $this->rules = [new MinimumNotice(0), new CounterHours($counterHours), ...$rules];
    }

    /**
     * A span on the shop's clock.
     *
     * @throws InvalidRental when it is longer than a rental lasts
     */
    public function interval(Interval $interval): Interval
    {
        if ($interval->seconds() > self::MAX_DAYS * 86_400) {
            throw InvalidRental::because(\sprintf('A rental lasts %d days at most.', self::MAX_DAYS));
        }

        return Interval::ofTimestamps($interval->from, $interval->until, $this->timezone);
    }

    /**
     * The days of the shop's calendar a rental touches, its first and its last included, however the shop bills.
     *
     * @return non-empty-list<string> as `Y-m-d`
     *
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function calendarDays(Interval $interval): array
    {
        $local = $this->interval($interval);
        $last = $local->start->setTimestamp($local->until - 1)->format('Y-m-d');
        $day = $local->start->setTime(12, 0);
        $days = [$day->format('Y-m-d')];

        while ($day->format('Y-m-d') < $last) {
            $day = $day->modify('+1 day');
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    /**
     * How many days a rental is billed, counted the shop's way: what a price per day multiplies. The preparation and
     * the turnaround are not among them.
     *
     * @return int at least one
     *
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function billedDays(Interval $interval): int
    {
        return match ($this->dayCount) {
            DayCount::Calendar => \count($this->calendarDays($interval)),
            DayCount::TwentyFourHours => intdiv($this->interval($interval)->seconds() + 86_399, 86_400),
        };
    }
}
