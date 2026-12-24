<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * One meaning of a word: its definition, its grammatical class, examples of use, and the words that mean the same or
 * the opposite in that meaning.
 */
final readonly class Sense
{
    /**
     * @param list<string> $examples
     * @param list<string> $synonyms the words of the same meaning, which the thesaurus offers
     * @param list<string> $antonyms the words of the opposite meaning
     *
     * @throws InvalidLexicalData without a definition, or with a blank example, synonym or antonym
     */
    public function __construct(
        public string $definition,
        public ?PartOfSpeech $partOfSpeech = null,
        public array $examples = [],
        public array $synonyms = [],
        public array $antonyms = [],
    ) {
        if ('' === trim($definition)) {
            throw InvalidLexicalData::because('A sense has a definition.');
        }
        foreach (['example' => $examples, 'synonym' => $synonyms, 'antonym' => $antonyms] as $kind => $texts) {
            foreach ($texts as $text) {
                if ('' === trim($text)) {
                    throw InvalidLexicalData::because(\sprintf('The sense "%s" has a blank %s.', $definition, $kind));
                }
            }
        }
    }
}
