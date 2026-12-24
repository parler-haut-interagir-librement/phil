<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * Checks a word against a speller and the project's own lexicon, and proposes corrections without making them.
 */
final readonly class SpellCheck
{
    /**
     * @param int $limit how many corrections to propose at most
     *
     * @throws InvalidLexicalData with a limit under one
     */
    public function __construct(
        private Speller $speller,
        private ProjectLexicon $lexicon = new ProjectLexicon(),
        private int $limit = 5,
    ) {
        if ($limit < 1) {
            throw InvalidLexicalData::because(\sprintf('At least one correction is proposed; got %d.', $limit));
        }
    }

    /**
     * @throws InvalidLexicalData for a language that is not a BCP 47 tag
     */
    public function check(string $word, string $language): Suggestions
    {
        if ($this->lexicon->contains($word) || $this->speller->isKnown($word, $language)) {
            return new Suggestions($word, true, []);
        }

        return new Suggestions($word, false, $this->speller->candidates($word, $language, $this->limit));
    }
}
