<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after the owner made a member a collaborator of a list, with identifiers only: the application may tell the collaborator.
 */
final readonly class CollaboratorAdded
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
    ) {
    }
}
