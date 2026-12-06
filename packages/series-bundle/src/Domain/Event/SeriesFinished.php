<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Event;

/**
 * A member read the last entry of a series they had not read: what a certificate of a course listens to. Identifiers
 * only.
 */
final readonly class SeriesFinished
{
    public function __construct(
        public string $seriesId,
        public string $member,
    ) {
    }
}
