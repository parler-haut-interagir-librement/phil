<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * The words a thesaurus offers for a headword, and the source whose licence and attribution they carry.
 */
final readonly class ThesaurusEntry
{
    /**
     * @param list<string> $synonyms
     * @param list<string> $antonyms
     */
    public function __construct(
        public string $headword,
        public string $language,
        public array $synonyms,
        public array $antonyms,
        public Source $source,
    ) {
    }
}
