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
     */
    public function __construct(
        public string $reference,
        public int $version,
        public int $rows,
        public string $erasedBy,
        public ?string $request = null,
    ) {
    }
}
