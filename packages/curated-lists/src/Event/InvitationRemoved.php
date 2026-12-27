<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a member declined the invitation to curate a list, or its owner withdrew it, with identifiers only.
 * Forgetting a member dispatches nothing.
 */
final readonly class InvitationRemoved
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
        /** The invited member who declined, or the owner who withdrew. */
        public string $by,
    ) {
    }
}
