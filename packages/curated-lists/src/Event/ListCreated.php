<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a member made a list, with identifiers only.
 */
final readonly class ListCreated
{
    public function __construct(
        public string $owner,
        public string $list,
    ) {
    }
}
