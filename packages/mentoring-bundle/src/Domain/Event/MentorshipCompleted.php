<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A mentorship brought to its end: the place to ask both people for their review. It carries identifiers only: a listener reads the rest.
 */
final readonly class MentorshipCompleted
{
    public function __construct(
        public string $mentorshipId,
    ) {
    }
}
