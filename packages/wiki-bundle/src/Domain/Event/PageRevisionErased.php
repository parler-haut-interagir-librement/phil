<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Event;

/**
 * One revision of a page was erased, at the request named when there is one, such as an erasure request of
 * phil/privacy-bundle. Identifiers only, never what was erased.
 */
final readonly class PageRevisionErased
{
    public function __construct(
        public string $pageId,
        public int $revision,
        public string $erasedBy,
        public ?string $request = null,
    ) {
    }
}
