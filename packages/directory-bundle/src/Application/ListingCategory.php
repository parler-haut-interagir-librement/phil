<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

/**
 * A category of a genre, for a page or a form: its name in a language, and how deep it is under the genre's branch, 0
 * for the first level.
 */
final readonly class ListingCategory
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public int $depth = 0,
    ) {
    }
}
