<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Event;

/**
 * A talk and all it held were removed.
 */
final readonly class TalkRemoved
{
    public function __construct(
        public string $talk,
    ) {
    }
}
