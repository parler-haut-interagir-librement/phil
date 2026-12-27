<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Message;

/**
 * Hands a message to its attendees, one message of the bus each.
 */
final readonly class AnnounceToAttendees
{
    public function __construct(
        public string $message,
    ) {
    }
}
