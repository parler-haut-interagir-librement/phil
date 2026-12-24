<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * A word of a language as a dictionary describes it: its senses, how it is said, and the source of the description.
 *
 * Two homographs, such as « avocat » the lawyer and « avocat » the fruit, may be two entries of the same headword.
 */
final readonly class Entry
{
    /**
     * The headword as dictionaries compare it: Unicode NFC, trimmed and case-folded.
     */
    public string $comparedHeadword;

    /**
     * @param string      $language      the BCP 47 tag of the entry's language, such as `fr` or `fr-CA`
     * @param list<Sense> $senses
     * @param string|null $pronunciation how the word is said, as its source writes it
     *
     * @throws InvalidLexicalData with a blank headword or one that is not UTF-8, an invalid language tag, no sense, or
     *                            a blank pronunciation
     */
    public function __construct(
        public string $headword,
        public string $language,
        public array $senses,
        public Source $source,
        public ?string $pronunciation = null,
    ) {
        $this->comparedHeadword = WordForm::key($headword) ?? throw InvalidLexicalData::because('An entry has a headword, written in UTF-8.');
        LanguageTag::fallbacks($language);
        if ([] === $senses) {
            throw InvalidLexicalData::because(\sprintf('The entry "%s" has at least one sense.', $headword));
        }
        if (null !== $pronunciation && '' === trim($pronunciation)) {
            throw InvalidLexicalData::because(\sprintf('The pronunciation of "%s" is given or left out, not blank.', $headword));
        }
    }
}
