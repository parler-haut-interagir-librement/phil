<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * A page was deleted with its revisions; its children went to its parent. Identifiers only.
 */
final readonly class PageDeleted
{
    public function __construct(
        public string $pageId,
        public string $wiki,
        public string $by,
    ) {
    }
}
