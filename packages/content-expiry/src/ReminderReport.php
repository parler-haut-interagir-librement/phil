<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

/**
 * What a run of the reminders did; those that failed are due again at the next one, until they are given up
 * on.
 */
final readonly class ReminderReport
{
    /**
     * @param int $failed  the reminders not sent, those given up on included
     * @param int $givenUp those that failed too many times, not tried any more
     */
    public function __construct(
        public int $sent,
        public int $failed,
        public int $givenUp = 0,
    ) {
    }
}
