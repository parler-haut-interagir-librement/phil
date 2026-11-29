<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A mentorship proposed, waiting for both people to accept it. It carries identifiers only: a listener reads the rest.
 */
final readonly class MentorshipProposed
{
    public function __construct(
        public string $mentorshipId,
        public string $programId,
    ) {
    }
}
