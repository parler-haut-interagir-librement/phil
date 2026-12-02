<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * The attendance of a member at an occurrence was recorded. Identifiers only: whether the member came is read from the
 * store by whoever may see it.
 */
final readonly class AttendanceRecorded
{
    public function __construct(
        public string $meetingId,
        public string $occurrence,
        public string $member,
    ) {
    }
}
