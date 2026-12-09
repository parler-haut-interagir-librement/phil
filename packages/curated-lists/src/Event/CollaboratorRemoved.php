<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a collaborator left a list or its owner took them off, with identifiers only. Forgetting a member dispatches nothing.
 */
final readonly class CollaboratorRemoved
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
    ) {
    }
}
