<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Messenger;

use Phil\MediaBundle\Application\MediaPurge;
use Phil\MediaBundle\Application\PurgeReport;

/**
 * Runs the purge of the media library when the schedule says so.
 */
final readonly class PurgeMediaHandler
{
    public function __construct(
        private MediaPurge $purge,
    ) {
    }

    public function __invoke(): PurgeReport
    {
        return $this->purge->purge();
    }
}
