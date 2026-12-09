<?php

declare(strict_types=1);

namespace Phil\UserLists\Event;

/**
 * Dispatched after a member was put on a list, with identifiers only. The member put on a list is never told: nothing here is meant to notify them.
 */
final readonly class MemberAdded
{
    public function __construct(
        public string $owner,
        public string $list,
        public string $member,
    ) {
    }
}
