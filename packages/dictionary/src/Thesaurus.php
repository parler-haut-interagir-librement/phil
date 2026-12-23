<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * The port behind which a thesaurus is read.
 */
interface Thesaurus
{
    /**
     * The synonyms and antonyms of a word in a language, one answer per source entry, each with its source.
     *
     * @return list<ThesaurusEntry> empty when no entry of the word has a synonym or an antonym
     *
     * @throws InvalidLexicalData for a language that is not a BCP 47 tag
     */
    public function lookUp(string $word, string $language): array;
}
