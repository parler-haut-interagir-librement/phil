<?php

declare(strict_types=1);

namespace Phil\UserLists\Event;

/**
 * Dispatched after a member deleted a list and its memberships, with identifiers only. Forgetting a member dispatches nothing.
 */
final readonly class ListDeleted
{
    public function __construct(
        public string $owner,
        public string $list,
    ) {
    }
}
