<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * A group was deleted, with its memberships, its meetings and their attendance. Identifiers only.
 */
final readonly class GroupDeleted
{
    public function __construct(
        public string $groupId,
        public string $deletedBy,
    ) {
    }
}
