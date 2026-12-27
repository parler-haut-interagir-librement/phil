<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * An attendee gave their feedback on a talk, or changed it. It never says who.
 */
final readonly class FeedbackGiven
{
    public function __construct(
        public string $talk,
    ) {
    }
}
