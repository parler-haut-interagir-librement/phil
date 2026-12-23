<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * A dictionary of the entries it is given: the glossary of a game, the terms of a site, or the test double of an
 * adapter.
 */
final readonly class InMemoryDictionary implements Dictionary
{
    /**
     * @var array<string, array<string, list<Entry>>> by lowercased language tag, then by WordForm key
     */
    private array $entries;

    public function __construct(Entry ...$entries)
    {
        $indexed = [];
        foreach ($entries as $entry) {
            $indexed[LanguageTag::fallbacks($entry->language)[0]][$entry->comparedHeadword][] = $entry;
        }
        $this->entries = $indexed;
    }

    public function lookUp(string $word, string $language): array
    {
        $tags = LanguageTag::fallbacks($language);
        $key = WordForm::key($word);
        if (null === $key) {
            return [];
        }
        foreach ($tags as $tag) {
            if (isset($this->entries[$tag][$key])) {
                return $this->entries[$tag][$key];
            }
        }

        return [];
    }
}
