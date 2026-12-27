<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * An event, its talks and all they held were removed; its speakers stay.
 */
final readonly class EventRemoved
{
    public function __construct(
        public string $event,
    ) {
    }
}
