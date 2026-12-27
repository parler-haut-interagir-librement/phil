<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A speaker and what they left were erased.
 */
final readonly class SpeakerErased
{
    public function __construct(
        public string $speaker,
    ) {
    }
}
