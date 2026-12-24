<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Contract;

use DateTimeImmutable;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;

/**
 * Up to when the digests of each frequency were swept, so that the first sweep after an outage takes up the days
 * without a digest.
 */
interface DigestRuns
{
    /** Null before the first sweep of the frequency. */
    public function coveredUntil(DigestFrequency $frequency): ?DateTimeImmutable;

    /** Leaves in place a later moment, which another server recorded meanwhile. */
    public function record(DigestFrequency $frequency, DateTimeImmutable $coveredUntil): void;
}
