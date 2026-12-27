<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

/**
 * A talk at a time that does not suit one of its speakers.
 */
final readonly class ScheduleConflict
{
    /**
     * @param string|null $other the other talk the speaker gives then, `null` when they are not available
     */
    public function __construct(
        public string $talk,
        public string $speaker,
        public ?string $other = null,
    ) {
    }
}
