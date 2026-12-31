<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\Exception\InvalidFeed;

/**
 * When a feed is read again: once a day at a fixed time, and, after a failure, again after a delay until it answers.
 */
final readonly class DailyRefresh
{
    /** The shortest delay after a failure, in minutes. */
    public const int MIN_RETRY = 5;

    /** The longest delay after a failure, in minutes: a day. */
    public const int MAX_RETRY = 1440;

    /**
     * @param int $retryMinutes the minutes from a failure to the next read
     *
     * @throws InvalidFeed when the time or the delay is out of bounds
     */
    public function __construct(
        public int $hour = 4,
        public int $minute = 0,
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
        public int $retryMinutes = 60,
    ) {
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            throw InvalidFeed::because(\sprintf('A feed is read at a time of the day, not %d:%02d.', $hour, $minute));
        }

        if ($retryMinutes < self::MIN_RETRY || $retryMinutes > self::MAX_RETRY) {
            throw InvalidFeed::because(\sprintf('A feed that failed is read again after %d to %d minutes, not %d.', self::MIN_RETRY, self::MAX_RETRY, $retryMinutes));
        }
    }

    /**
     * A feed never checked is due.
     */
    public function isDue(?FeedState $state, DateTimeImmutable $now): bool
    {
        if (!$state?->checkedAt instanceof DateTimeImmutable || $state->checkedAt < $this->last($now)) {
            return true;
        }

        return $state->isFailing() && $state->checkedAt->add(new DateInterval(\sprintf('PT%dM', $this->retryMinutes))) <= $now;
    }

    /**
     * The last time the fixed time came.
     */
    private function last(DateTimeImmutable $now): DateTimeImmutable
    {
        $today = $now->setTimezone($this->timezone)->setTime($this->hour, $this->minute);

        return $today <= $now ? $today : $today->modify('-1 day')->setTime($this->hour, $this->minute);
    }
}
