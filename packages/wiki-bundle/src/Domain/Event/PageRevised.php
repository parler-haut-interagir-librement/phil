<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * A page has a new revision — a revision restored from an older one names it. Identifiers only.
 */
final readonly class PageRevised
{
    public function __construct(
        public string $pageId,
        public int $revision,
        public string $author,
        public ?int $restoredFrom = null,
    ) {
    }
}
