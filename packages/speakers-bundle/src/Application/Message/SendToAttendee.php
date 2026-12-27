<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Message;

/**
 * Sends a message to one attendee.
 */
final readonly class SendToAttendee
{
    public function __construct(
        public string $message,
        public string $attendee,
    ) {
    }
}
