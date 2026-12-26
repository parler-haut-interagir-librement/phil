<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * Slides were added to a talk, or removed from it.
 */
final readonly class SlidesChanged
{
    public function __construct(
        public string $talk,
    ) {
    }
}
