<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * A meeting was scheduled or rescheduled. Identifiers only.
 */
final readonly class MeetingScheduled
{
    public function __construct(
        public string $meetingId,
        public string $groupId,
    ) {
    }
}
