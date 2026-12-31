<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Messenger;

use Phil\AvailabilityBundle\Application\AvailabilityPurge;

/**
 * Handles `PurgeAvailability`, by the `handles` of its tag.
 */
final readonly class PurgeAvailabilityHandler
{
    public function __construct(
        private AvailabilityPurge $purge,
    ) {
    }

    public function __invoke(): void
    {
        $this->purge->run();
    }
}
