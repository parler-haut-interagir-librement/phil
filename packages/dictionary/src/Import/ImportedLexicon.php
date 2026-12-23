<?php

declare(strict_types=1);

namespace Phil\Dictionary\Import;

use Phil\Dictionary\ProjectLexicon;

/**
 * The words a lexicon file gave, with their frequencies, and the lines it left out.
 */
final readonly class ImportedLexicon
{
    /**
     * @param array<array-key, int> $frequencies each word as written in the file, and how often it occurs
     * @param list<Rejection>       $rejections
     */
    public function __construct(
        public array $frequencies,
        public array $rejections,
    ) {
    }

    /**
     * The words, to be accepted as written by SpellCheck.
     */
    public function projectLexicon(): ProjectLexicon
    {
        // PHP turns a numeric key, such as the numeral « 1000 », into an integer.
        return new ProjectLexicon(...array_map(strval(...), array_keys($this->frequencies)));
    }
}
