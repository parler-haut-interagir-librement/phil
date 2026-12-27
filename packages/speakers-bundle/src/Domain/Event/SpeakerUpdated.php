<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A speaker's profile, contact or public page changed.
 */
final readonly class SpeakerUpdated
{
    public function __construct(
        public string $speaker,
    ) {
    }
}
