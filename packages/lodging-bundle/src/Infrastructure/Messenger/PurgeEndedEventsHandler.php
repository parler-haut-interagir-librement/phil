<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Messenger;

use Phil\LodgingBundle\Application\Lodging;

/**
 * Purges the lodging data of the events that ended long enough ago, when the schedule says so.
 */
final readonly class PurgeEndedEventsHandler
{
    public function __construct(
        private Lodging $lodging,
    ) {
    }

    /**
     * @return list<non-empty-string> the events purged
     */
    public function __invoke(): array
    {
        return $this->lodging->purgeEnded();
    }
}
