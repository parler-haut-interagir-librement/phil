<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A proposed mentorship one person refused. It carries identifiers only: a listener reads the rest.
 */
final readonly class MentorshipDeclined
{
    public function __construct(
        public string $mentorshipId,
    ) {
    }
}
