<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A speaker wrote to the attendees of their talk.
 */
final readonly class AttendeesMessaged
{
    public function __construct(
        public string $talk,
        public string $message,
    ) {
    }
}
