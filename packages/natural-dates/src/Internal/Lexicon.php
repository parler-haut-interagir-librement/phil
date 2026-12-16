<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use Phil\NaturalDates\Exception\InvalidLanguage;
use Phil\NaturalDates\Language;
use Phil\NaturalDates\Word;
use Phil\NaturalDates\WordKind;

/**
 * The words of a language, folded as the text is, so that "après-demain" and "apres-demain" meet.
 *
 * @internal
 */
final readonly class Lexicon
{
    private const array FOLD = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'œ' => 'oe', 'ú' => 'u',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
    ];

    private const string PHRASE = "/^[a-z']+(?:-[a-z']+)*(?: [a-z']+(?:-[a-z']+)*)*$/";

    /**
     * @param array<string, Word> $words folded phrase => meaning
     */
    private function __construct(
        public array $words,
        public int $longestPhrase,
    ) {
    }

    public static function of(Language $language): self
    {
        $words = [];
        $longest = 1;

        foreach ($language->words() as $phrase => $word) {
            $folded = self::fold($phrase);

            if (1 !== preg_match(self::PHRASE, $folded)) {
                throw new InvalidLanguage(\sprintf('The phrase "%s" of the language "%s" is not lowercase words.', $phrase, $language->code()));
            }

            if (\in_array($word->kind, [WordKind::Date, WordKind::Dash], true)) {
                throw new InvalidLanguage(\sprintf('The phrase "%s" of the language "%s" means what only the tokenizer reads.', $phrase, $language->code()));
            }

            if (isset($words[$folded])) {
                throw new InvalidLanguage(\sprintf('The phrase "%s" of the language "%s" is named twice.', $folded, $language->code()));
            }

            $words[$folded] = $word;
            $longest = max($longest, substr_count($folded, ' ') + 1);
        }

        return new self($words, $longest);
    }

    /**
     * Lowercase, without accents, with straight apostrophes and plain dashes.
     */
    public static function fold(string $text): string
    {
        $text = strtr(mb_strtolower($text, 'UTF-8'), self::FOLD);
        $text = (string) preg_replace('/[\x{2018}\x{2019}\x{02BC}`\x{00B4}]/u', "'", $text);

        return (string) preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $text);
    }
}
