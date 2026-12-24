<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * A speller over word lists with their frequencies: the candidates of a word are the listed words at most
 * MAX_DISTANCE edits away, the nearest first, then the most frequent.
 *
 * Every listed word is compared with the typed one: it suits a glossary or a list of some thousands of words, not a
 * whole language, which Hunspell serves.
 */
final readonly class WordListSpeller implements Speller
{
    public const int MAX_DISTANCE = 2;

    /**
     * @var array<string, array<array-key, array{string, int}>> by lowercased language tag, then by WordForm key: the
     *                                                          word as listed and its frequency
     */
    private array $words;

    /**
     * @param array<string, array<array-key, int>> $frequencies by language tag: each word and how often it occurs
     *
     * @throws InvalidLexicalData with an invalid language tag, a blank word or one that is not UTF-8, or a negative
     *                            frequency
     */
    public function __construct(array $frequencies)
    {
        $words = [];
        foreach ($frequencies as $language => $list) {
            $tag = LanguageTag::fallbacks($language)[0];
            foreach ($list as $word => $frequency) {
                $word = (string) $word;
                $key = WordForm::key($word);
                if (null === $key) {
                    throw InvalidLexicalData::because(\sprintf('The word list of "%s" holds a blank word or one that is not UTF-8.', $language));
                }
                if ($frequency < 0) {
                    throw InvalidLexicalData::because(\sprintf('The frequency of "%s" is not negative; got %d.', $word, $frequency));
                }
                $words[$tag][$key] = [$word, $frequency];
            }
        }
        // Sorted once by key, so that candidates of equal reach come in the same order on every run.
        $this->words = array_map(static function (array $byKey): array {
            ksort($byKey, \SORT_STRING);

            return $byKey;
        }, $words);
    }

    public function isKnown(string $word, string $language): bool
    {
        $list = $this->listOf($language);
        $key = WordForm::key($word);

        return null !== $key && isset($list[$key]);
    }

    public function candidates(string $word, string $language, int $limit): array
    {
        if ($limit < 1) {
            throw InvalidLexicalData::because(\sprintf('At least one candidate is asked for; got %d.', $limit));
        }
        $list = $this->listOf($language);
        $key = WordForm::key($word);
        if (null === $key || mb_strlen($key, 'UTF-8') > WordForm::MAX_LENGTH) {
            return [];
        }
        $length = mb_strlen($key, 'UTF-8');
        $scored = [];
        foreach ($list as $listedKey => [$listed, $frequency]) {
            // PHP turns a numeric key, such as the numeral « 1000 », into an integer.
            $listedKey = (string) $listedKey;
            // Each letter more or less is an edit: the lengths rule most words out before the costly comparison.
            if (abs($length - mb_strlen($listedKey, 'UTF-8')) > self::MAX_DISTANCE) {
                continue;
            }
            $distance = EditDistance::between($key, $listedKey);
            if ($distance > 0 && $distance <= self::MAX_DISTANCE) {
                $scored[] = [$distance, $frequency, $listed];
            }
        }
        // Nearest, then most frequent; the sort is stable, so a tie keeps the order of the keys.
        usort($scored, static fn (array $a, array $b): int => [$a[0], $b[1]] <=> [$b[0], $a[1]]);

        return \array_slice(array_column($scored, 2), 0, $limit);
    }

    /**
     * The word list of the most precise tag that has one: `fr-CA`, else `fr`.
     *
     * @return array<array-key, array{string, int}>
     */
    private function listOf(string $language): array
    {
        foreach (LanguageTag::fallbacks($language) as $tag) {
            if (isset($this->words[$tag])) {
                return $this->words[$tag];
            }
        }

        return [];
    }
}
