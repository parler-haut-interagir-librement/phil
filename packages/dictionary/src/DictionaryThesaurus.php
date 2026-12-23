<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * A thesaurus read from the synonyms and antonyms of a dictionary's senses, so that one import serves both.
 */
final readonly class DictionaryThesaurus implements Thesaurus
{
    public function __construct(private Dictionary $dictionary)
    {
    }

    public function lookUp(string $word, string $language): array
    {
        $answers = [];
        foreach ($this->dictionary->lookUp($word, $language) as $entry) {
            $synonyms = [];
            $antonyms = [];
            foreach ($entry->senses as $sense) {
                array_push($synonyms, ...$sense->synonyms);
                array_push($antonyms, ...$sense->antonyms);
            }
            if ([] === $synonyms && [] === $antonyms) {
                continue;
            }
            // A word shared by two senses is offered once, where its first sense puts it.
            $answers[] = new ThesaurusEntry(
                $entry->headword,
                $entry->language,
                array_values(array_unique($synonyms)),
                array_values(array_unique($antonyms)),
                $entry->source,
            );
        }

        return $answers;
    }
}
