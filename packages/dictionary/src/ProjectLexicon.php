<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * The words a project accepts beyond its dictionary, in every language: the names of a game world, its places and its
 * jargon. SpellCheck takes them as written and proposes nothing in their place, even when a common word is one letter
 * away.
 */
final readonly class ProjectLexicon
{
    /**
     * @var array<string, string> the words as first given, by WordForm key
     */
    private array $words;

    /**
     * @throws InvalidLexicalData with a blank word or one that is not UTF-8
     */
    public function __construct(string ...$words)
    {
        $indexed = [];
        foreach ($words as $word) {
            $key = WordForm::key($word);
            if (null === $key) {
                throw InvalidLexicalData::because('A project lexicon holds words, written in UTF-8.');
            }
            $indexed[$key] ??= $word;
        }
        $this->words = $indexed;
    }

    /**
     * Compared as WordForm compares words, so « ÉLODIE » at the head of a title is accepted with « Élodie ».
     */
    public function contains(string $word): bool
    {
        $key = WordForm::key($word);

        return null !== $key && isset($this->words[$key]);
    }

    /**
     * @throws InvalidLexicalData with a blank word or one that is not UTF-8
     */
    public function with(string ...$words): self
    {
        return new self(...array_values($this->words), ...$words);
    }

    /**
     * @return list<string>
     */
    public function words(): array
    {
        return array_values($this->words);
    }
}
