<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A meeting the people of a mentorship held. It carries identifiers only: a listener reads the rest.
 */
final readonly class MeetingRecorded
{
    public function __construct(
        public string $meetingId,
        public string $mentorshipId,
    ) {
    }
}
