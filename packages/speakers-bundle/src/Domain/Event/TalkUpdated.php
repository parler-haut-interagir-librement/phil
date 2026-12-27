<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * The text, the time, the speakers or the publication of a talk changed.
 */
final readonly class TalkUpdated
{
    public function __construct(
        public string $talk,
    ) {
    }
}
