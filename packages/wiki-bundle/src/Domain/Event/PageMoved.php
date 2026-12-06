<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * A page was renamed or moved in the tree; a rename leaves its former slug redirecting to it. Identifiers only.
 */
final readonly class PageMoved
{
    public function __construct(
        public string $pageId,
        public string $by,
        public ?string $formerSlug = null,
    ) {
    }
}
