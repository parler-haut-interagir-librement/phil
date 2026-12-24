<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * The port behind which a dictionary is read: a word list in memory, imported data or a remote service.
 */
interface Dictionary
{
    /**
     * The entries of a word in a language, compared as WordForm compares words. The most precise language tag that
     * has entries for the word answers: `fr-CA`, else `fr`.
     *
     * @return list<Entry> empty when the word is unknown in the language
     *
     * @throws InvalidLexicalData for a language that is not a BCP 47 tag
     */
    public function lookUp(string $word, string $language): array;
}
