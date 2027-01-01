<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application;

use Phil\DirectoryBundle\Domain\Model\Listing;

/**
 * A genre of the directory: its key, the path its pages are served under, its title, and what it adds to its listings —
 * the schema of its own fields, the key of the category whose branch holds its categories, opening hours —, and what its
 * pages show.
 */
final readonly class Genre
{
    public string $key;

    public string $path;

    public function __construct(
        string $key,
        string $path,
        public string $title,
        public ?string $fields = null,
        public ?string $categories = null,
        public bool $openingHours = false,
        /** Whether the list of the genre shows the listings that are closed. */
        public bool $listClosed = true,
        /** Whether the page of a listing shows its address and its contact card. */
        public bool $contactDetails = false,
        /** Whether someone signed in may claim a listing of the genre. */
        public bool $claims = false,
        /** Whether the page of a listing offers to report it, with `phil/moderation-bundle`. */
        public bool $reports = false,
        /** Whether the genre has a page of its listings by distance. */
        public bool $nearby = false,
    ) {
        $this->key = Listing::genreKey($key);
        $this->path = trim($path, '/');
    }
}
