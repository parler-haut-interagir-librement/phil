<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A speaker said when they are available for an event, or took it back.
 */
final readonly class AvailabilityGiven
{
    public function __construct(
        public string $event,
        public string $speaker,
    ) {
    }
}
