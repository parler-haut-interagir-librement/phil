<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

/**
 * What a run of the reminders did; those that failed are due again at the next one.
 */
final readonly class ReminderReport
{
    public function __construct(
        public int $sent,
        public int $failed,
    ) {
    }
}
