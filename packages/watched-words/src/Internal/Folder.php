<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Internal;

use Normalizer;
use Phil\WatchedWords\Evasion;

/**
 * Splits a text or a pattern into words and folds each word to the form the scanner compares.
 *
 * A word is a run of letters, digits and marks; `@` and `$` may start it and `@`, `$` and `!` may join two runs, so that
 * `$hit`, `@ss` and `sh!t` stay one word while `hello!` ends before its `!`. Invisible format characters, such as a
 * zero-width space, stay inside a word and are dropped when it is folded. Patterns also take `*` as a letter.
 *
 * @internal
 */
final readonly class Folder
{
    public const string STAR = '*';

    private const string TEXT_WORD = '/(?:[@$]++)?[\p{L}\p{N}\p{M}][\p{L}\p{N}\p{M}\p{Cf}]*+(?:[@$!]++[\p{L}\p{N}\p{M}\p{Cf}]++)*+/u';

    private const string PATTERN_WORD = '/(?:[@$]++)?[\p{L}\p{N}\p{M}*]++(?:[@$!]++[\p{L}\p{N}\p{M}*]++)*+/u';

    /** A letter, a digit or a sign of the leetspeak standing alone, neither inside a word nor at the end of one, and the spaces and dots after it. */
    private const string LONE_LETTER = '/(?<![\p{L}\p{N}\p{M}])(?<![\p{L}\p{N}\p{M}][@$!])([\p{L}\p{N}@$!]\p{M}*+\p{Cf}*+)(?![@$!]*+[\p{L}\p{N}\p{M}])([\h.]*+)/u';

    private const array LEETSPEAK = [
        '0' => 'o',
        '1' => 'i',
        '!' => 'i',
        '3' => 'e',
        '4' => 'a',
        '@' => 'a',
        '5' => 's',
        '$' => 's',
        '7' => 't',
    ];

    /** Lowercase Cyrillic and Greek letters drawn like a Latin letter, once case is folded. */
    private const array LOOKALIKES = [
        'а' => 'a',
        'в' => 'b',
        'е' => 'e',
        'һ' => 'h',
        'н' => 'h',
        'і' => 'i',
        'ј' => 'j',
        'к' => 'k',
        'м' => 'm',
        'о' => 'o',
        'р' => 'p',
        'ԛ' => 'q',
        'с' => 'c',
        'ѕ' => 's',
        'т' => 't',
        'у' => 'y',
        'х' => 'x',
        'ԝ' => 'w',
        'α' => 'a',
        'β' => 'b',
        'ε' => 'e',
        'ι' => 'i',
        'κ' => 'k',
        'ν' => 'v',
        'ο' => 'o',
        'ρ' => 'p',
        'τ' => 't',
        'υ' => 'u',
        'χ' => 'x',
    ];

    public function __construct(
        private Evasion $evasion,
    ) {
    }

    /**
     * The words of a valid UTF-8 text, each with its byte offset; null when the expression engine gives up.
     *
     * @return list<array{string, int}>|null
     */
    public static function words(string $text, bool $pattern = false): ?array
    {
        if (false === preg_match_all($pattern ? self::PATTERN_WORD : self::TEXT_WORD, $text, $matches, \PREG_OFFSET_CAPTURE)) {
            return null;
        }

        return $matches[0];
    }

    /**
     * The letters of a valid UTF-8 text that stand alone, each with its byte offset and the spaces and dots after it;
     * null when the expression engine gives up.
     *
     * @return list<array{string, int, string}>|null
     */
    public static function loneLetters(string $text): ?array
    {
        if (false === preg_match_all(self::LONE_LETTER, $text, $matches, \PREG_OFFSET_CAPTURE)) {
            return null;
        }

        return array_map(static fn (array $letter, array $separator): array => [$letter[0], $letter[1], $separator[0]], $matches[1], $matches[2]);
    }

    /**
     * A word as typed, in its composed Unicode form: what a case-sensitive entry compares.
     */
    public static function raw(string $word): string
    {
        $word = (string) preg_replace('/\p{Cf}++/u', '', $word);
        $composed = Normalizer::normalize($word, Normalizer::FORM_C);

        return \is_string($composed) ? $composed : $word;
    }

    /**
     * A word with case, compatibility forms and accents folded, then the tricks of the evasion settings undone.
     */
    public function fold(string $word): string
    {
        if (1 !== preg_match('/[\x80-\xff]/', $word)) {
            $folded = strtolower($word);
        } else {
            $folded = mb_convert_case($word, \MB_CASE_FOLD, 'UTF-8');
            $decomposed = Normalizer::normalize($folded, Normalizer::FORM_KD);
            $folded = (string) preg_replace('/[\p{Mn}\p{Me}\p{Cf}]++/u', '', \is_string($decomposed) ? $decomposed : $folded);

            if ($this->evasion->lookalikes) {
                $folded = strtr($folded, self::LOOKALIKES);
            }
        }

        return $this->evasion->leetspeak ? strtr($folded, self::LEETSPEAK) : $folded;
    }

    /**
     * The letters of a folded word, each with how many times it repeats in a row when repeats are folded, or one by one
     * otherwise; runs of `*` in a pattern become one star.
     *
     * @return list<array{string, int}>
     */
    public static function elements(string $word, bool $collapse): array
    {
        $elements = [];
        $last = -1;

        foreach (mb_str_split($word, 1, 'UTF-8') as $char) {
            if ($last >= 0 && $elements[$last][0] === $char && ($collapse || self::STAR === $char)) {
                ++$elements[$last][1];

                continue;
            }

            $elements[] = [$char, 1];
            ++$last;
        }

        return $elements;
    }

    /**
     * The letters of a word, without how many times each repeats: what its lookup key is made of.
     *
     * @param list<array{string, int}> $elements
     */
    public static function key(array $elements): string
    {
        return implode('', array_column($elements, 0));
    }

    /**
     * Whether repeated letters are read as one.
     */
    public function collapses(): bool
    {
        return $this->evasion->repeats;
    }
}
