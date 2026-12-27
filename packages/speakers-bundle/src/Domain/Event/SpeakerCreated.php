<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A speaker was created.
 */
final readonly class SpeakerCreated
{
    public function __construct(
        public string $speaker,
    ) {
    }
}
