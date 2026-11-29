<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A mentorship both people accepted. It carries identifiers only: a listener reads the rest.
 */
final readonly class MentorshipStarted
{
    public function __construct(
        public string $mentorshipId,
    ) {
    }
}
