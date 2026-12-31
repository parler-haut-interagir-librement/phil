<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Messenger;

use Phil\AvailabilityBundle\Application\HolidayFeeds;

/**
 * Handles `RefreshHolidays`, by the `handles` of its tag. A feed that fails does not fail the message: it is read again
 * after its own delay, not by the retries of Messenger.
 */
final readonly class RefreshHolidaysHandler
{
    public function __construct(
        private HolidayFeeds $feeds,
    ) {
    }

    public function __invoke(): void
    {
        $this->feeds->refreshDue();
    }
}
