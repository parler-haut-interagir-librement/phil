<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A proposal taken back, or an active mentorship stopped early. It carries identifiers only: a listener reads the rest.
 */
final readonly class MentorshipWithdrawn
{
    public function __construct(
        public string $mentorshipId,
    ) {
    }
}
