<?php

declare(strict_types=1);

namespace Phil\UserLists\Event;

/**
 * Dispatched after a member was taken off a list by its owner, with identifiers only. Forgetting a member dispatches nothing.
 */
final readonly class MemberRemoved
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
    ) {
    }
}
