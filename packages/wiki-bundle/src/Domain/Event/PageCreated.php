<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * A member created a page in a wiki. Identifiers only.
 */
final readonly class PageCreated
{
    public function __construct(
        public string $pageId,
        public string $wiki,
        public string $author,
    ) {
    }
}
