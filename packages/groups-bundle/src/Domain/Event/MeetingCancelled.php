<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * A meeting was cancelled, with its attendance. Identifiers only.
 */
final readonly class MeetingCancelled
{
    public function __construct(
        public string $meetingId,
        public string $groupId,
    ) {
    }
}
