<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Publication;

/**
 * One version of a content was erased, at the request named when there is one, such as an erasure request of
 * phil/privacy-bundle. Identifiers only, never what was erased.
 */
final readonly class VersionErased
{
    /**
     * @param string $reference the content, as `ContentReference::toString()` writes it
     * @param int    $rows      how many draft rows — the shared one and one per locale — were removed
     * @param int    $copies    how many working copies of the content — autosaves and named drafts — were removed with it
     */
    public function __construct(
        public string $reference,
        public int $version,
        public int $rows,
        public int $copies,
        public string $erasedBy,
        public ?string $request = null,
    ) {
    }
}
