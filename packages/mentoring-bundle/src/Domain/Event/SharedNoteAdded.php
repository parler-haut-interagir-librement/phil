<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A note one person shared with the other; a private note sends no event. It carries identifiers only: a listener reads the rest.
 */
final readonly class SharedNoteAdded
{
    public function __construct(
        public string $noteId,
        public string $mentorshipId,
    ) {
    }
}
