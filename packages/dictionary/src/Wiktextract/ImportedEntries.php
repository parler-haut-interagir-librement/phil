<?php

declare(strict_types=1);

namespace Phil\Dictionary\Wiktextract;

use Phil\Dictionary\Entry;
use Phil\Dictionary\Import\Rejection;
use Phil\Dictionary\InMemoryDictionary;

/**
 * The entries a Wiktextract dump gave, and the lines it left out.
 */
final readonly class ImportedEntries
{
    /**
     * @param list<Entry>     $entries
     * @param list<Rejection> $rejections
     */
    public function __construct(
        public array $entries,
        public array $rejections,
    ) {
    }

    public function dictionary(): InMemoryDictionary
    {
        return new InMemoryDictionary(...$this->entries);
    }
}
