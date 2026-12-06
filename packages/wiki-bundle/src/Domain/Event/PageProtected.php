<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * A page was protected, or its protection lifted. Identifiers only.
 */
final readonly class PageProtected
{
    public function __construct(
        public string $pageId,
        public string $by,
        public bool $protected,
    ) {
    }
}
