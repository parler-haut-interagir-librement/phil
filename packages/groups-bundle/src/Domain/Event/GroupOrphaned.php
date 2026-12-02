<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

/**
 * A group was left without an organizer when its last one was forgotten: the administration takes it over. Identifiers only.
 */
final readonly class GroupOrphaned
{
    public function __construct(
        public string $groupId,
    ) {
    }
}
