<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Import;

use DateTimeImmutable;
use Phil\IndexingConsent\Indexing;

/**
 * A listing as it was somewhere else — another table, another site —, to create here with its addresses and its dates.
 */
final readonly class ImportedListing
{
    /**
     * @param string                              $key         what names it where it comes from, such as `museum:12`: a
     *                                                         key is imported once
     * @param array<string, array<string, mixed>> $contents    what it says, by locale: the data `Directory::create()`
     *                                                         takes, its `slug` included
     * @param string|null                         $author      the identifier of its author, or `null` without one
     * @param list<string>                        $editors
     * @param DateTimeImmutable|null              $createdAt   when it was first written; now by default
     * @param DateTimeImmutable|null              $publishedAt when it was last published; `null` leaves it a draft
     * @param Indexing|null                       $indexing    who finds it; what its genre gives a new listing by default
     * @param bool                                $closed      whether what it lists is closed, which a date also says
     */
    public function __construct(
        public string $key,
        public string $genre,
        public array $contents,
        public ?string $author = null,
        public array $editors = [],
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $publishedAt = null,
        public ?Indexing $indexing = null,
        public bool $closed = false,
        public ?DateTimeImmutable $closedOn = null,
    ) {
    }
}
