<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * What a spell check found for a word: the word as typed, whether it is known, and the corrections to show beside it.
 * Nothing is replaced until the writer chooses.
 */
final readonly class Suggestions
{
    /**
     * @param list<string> $candidates the likeliest first; empty for a known word
     */
    public function __construct(
        public string $typed,
        public bool $isKnown,
        public array $candidates,
    ) {
    }

    /**
     * The word to keep: the one typed, unless the writer picked one of the candidates.
     *
     * @throws InvalidLexicalData for a choice that is not one of the candidates
     */
    public function choose(?string $candidate = null): string
    {
        if (null === $candidate) {
            return $this->typed;
        }
        if (!\in_array($candidate, $this->candidates, true)) {
            throw InvalidLexicalData::because(\sprintf('"%s" is not one of the corrections offered for "%s".', $candidate, $this->typed));
        }

        return $candidate;
    }
}
