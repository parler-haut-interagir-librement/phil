<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after the owner changed the title, description, access or rank of a list, with identifiers only.
 */
final readonly class ListUpdated
{
    public function __construct(
        public string $owner,
        public string $list,
    ) {
    }
}
