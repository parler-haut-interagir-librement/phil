<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * A group was created; its creator is its first organizer. Identifiers only.
 */
final readonly class GroupCreated
{
    public function __construct(
        public string $groupId,
        public string $createdBy,
    ) {
    }
}
