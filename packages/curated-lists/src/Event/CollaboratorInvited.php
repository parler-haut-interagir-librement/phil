<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after the owner invited a member to curate a list, with identifiers only: the application may tell the member,
 * who answers.
 */
final readonly class CollaboratorInvited
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
    ) {
    }
}
