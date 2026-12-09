<?php

declare(strict_types=1);

namespace Phil\UserLists\Event;

/**
 * Dispatched after a member changed the title, description, visibility or settings of a list, with identifiers only.
 */
final readonly class ListUpdated
{
    public function __construct(
        public string $owner,
        public string $list,
    ) {
    }
}
