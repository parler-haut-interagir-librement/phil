<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use Phil\Availability\CalendarDays;
use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Exception\InvalidHoliday;
use Psr\Clock\ClockInterface;

/**
 * Reads the feeds of holidays again, and keeps the last holidays read when one fails. A feed that gives no holiday for
 * the period is a failure too: a calendar emptied by mistake does not open every holiday.
 *
 * Two processes that refresh one feed at once read it twice; the last to save wins.
 */
final readonly class FeedRefresher
{
    /** The most days read before today, or after. */
    public const int MAX_DAYS = 3660;

    /**
     * @param int $past  the days kept before today, on the clock of the schedule
     * @param int $ahead the days read after today: as far as bookings are taken, at least
     *
     * @throws InvalidFeed when a number of days is out of bounds
     */
    public function __construct(
        private HolidaySource $source,
        private FeedStateStore $states,
        private ClockInterface $clock,
        private DailyRefresh $schedule = new DailyRefresh(),
        private int $past = 31,
        private int $ahead = 731,
        private HolidayExpander $expander = new HolidayExpander(),
    ) {
        if ($past < 0 || $past > self::MAX_DAYS || $ahead < 1 || $ahead > self::MAX_DAYS) {
            throw InvalidFeed::because(\sprintf('Holidays are read up to %d days before today, and 1 to %d days after.', self::MAX_DAYS, self::MAX_DAYS));
        }
    }

    /**
     * Reads a feed now, due or not, and saves its state.
     */
    public function refresh(HolidayFeed $feed): FeedState
    {
        $now = $this->clock->now();
        $today = CalendarDays::of($now, $this->schedule->timezone);
        $state = $this->states->load($feed->id) ?? FeedState::of($feed);

        try {
            $holidays = $this->expander->between($this->source->read($feed), CalendarDays::shift($today, -$this->past), CalendarDays::shift($today, $this->ahead));
            $state = [] === $holidays ? $state->failed('The feed gives no holiday for the period read.', $now) : $state->succeeded($holidays, $now);
        } catch (HolidaySourceFailed|InvalidDay|InvalidHoliday $failure) {
            $state = $state->failed($failure->getMessage(), $now);
        }

        $this->states->save($state);

        return $state;
    }

    /**
     * Reads the feeds that are due, and leaves the others.
     *
     * @param iterable<HolidayFeed> $feeds
     *
     * @return list<FeedState> one for each feed read
     */
    public function refreshDue(iterable $feeds): array
    {
        $states = [];

        foreach ($feeds as $feed) {
            if ($this->schedule->isDue($this->states->load($feed->id), $this->clock->now())) {
                $states[] = $this->refresh($feed);
            }
        }

        return $states;
    }
}
