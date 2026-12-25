<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Messenger;

use Phil\CarpoolBundle\Application\CarpoolEvents;

/**
 * Deletes the carpool of the events that ended long enough ago, when the schedule or the application says so.
 */
final readonly class PurgeEndedEventsHandler
{
    public function __construct(
        private CarpoolEvents $events,
    ) {
    }

    public function __invoke(): void
    {
        $this->events->purgeEnded();
    }
}
