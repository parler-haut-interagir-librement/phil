<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after the owner deleted a list and its entries, with identifiers only. Forgetting a member dispatches nothing.
 */
final readonly class ListDeleted
{
    public function __construct(
        public string $owner,
        public string $list,
    ) {
    }
}
