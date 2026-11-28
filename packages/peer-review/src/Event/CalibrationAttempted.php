<?php

declare(strict_types=1);

namespace Phil\PeerReview\Event;

/**
 * A reviewer attempted a calibration example.
 */
final readonly class CalibrationAttempted
{
    public function __construct(
        public string $activity,
        public string $example,
        public string $reviewer,
        public bool $agreed,
    ) {
    }
}
