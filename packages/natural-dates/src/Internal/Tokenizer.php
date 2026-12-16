<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Word;

/**
 * Cuts a text into the words of a language: numbers, times and ISO 8601 dates are read the same in every language,
 * the rest by the lexicon, the longest phrase first; an unknown word stops the reading.
 *
 * @internal
 */
final class Tokenizer
{
    public const int MAX_LENGTH = 200;

    private const string PIECE = '/'
        .'(?<isoYear>\d{4})-(?<isoMonth>\d{2})-(?<isoDay>\d{2})(?![\d-])'
        .'|(?<clockHour>\d{1,2})\s?[h:]\s?(?<clockMinute>\d{2})(?!\d)(?:\s?(?<clockMeridiem>[ap]m)\b)?'
        .'|(?<meridiemHour>\d{1,2})\s?(?<meridiem>[ap]m)\b'
        .'|(?<hour>\d{1,2})\s?h\b'
        .'|(?<ordinal>\d{1,2})(?:ere|er|re|e|st|nd|rd|th)\b'
        .'|(?<number>\d+)'
        .'|(?<dash>-)'
        ."|(?<word>[a-z']+(?:-[a-z']+)*)"
        .'|(?<other>\S)/u';

    /**
     * @return list<Token>
     */
    public static function tokenize(string $text, Lexicon $lexicon): array
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new UnreadableDate(Problem::InvalidText);
        }

        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new UnreadableDate(Problem::TooLong);
        }

        $text = (string) preg_replace('/\b([ap])\.\s?m\b\.?/', '$1m', Lexicon::fold($text));
        $text = trim((string) preg_replace('/[\s\p{Z},;.!?()\[\]«»"]+/u', ' ', $text));

        if ('' === $text) {
            throw new UnreadableDate(Problem::Empty);
        }

        preg_match_all(self::PIECE, $text, $pieces, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $tokens = [];
        $words = [];

        foreach ($pieces as $piece) {
            if (null !== $piece['word']) {
                $words[] = $piece['word'];

                continue;
            }

            array_push($tokens, ...self::words($words, $lexicon));
            $words = [];
            $tokens[] = self::piece($piece);
        }

        return [...$tokens, ...self::words($words, $lexicon)];
    }

    /**
     * @param array<int|string, string|null> $match
     */
    private static function piece(array $match): Token
    {
        $text = $match[0] ?? '';

        return new Token(match (true) {
            null !== $match['isoYear'] => Word::date((int) $match['isoYear'], (int) $match['isoMonth'], (int) $match['isoDay']),
            null !== $match['clockHour'] => self::time((int) $match['clockHour'], (int) $match['clockMinute'], $match['clockMeridiem'], $text),
            null !== $match['meridiemHour'] => self::time((int) $match['meridiemHour'], 0, $match['meridiem'], $text),
            null !== $match['hour'] => self::time((int) $match['hour'], 0, null, $text),
            null !== $match['ordinal'] => self::ordinal((int) $match['ordinal'], $text),
            null !== $match['number'] => self::number($match['number']),
            null !== $match['dash'] => Word::dash(),
            default => throw new UnreadableDate(Problem::UnknownWord, $text),
        }, $text);
    }

    private static function time(int $hour, int $minute, ?string $meridiem, string $text): Word
    {
        if (null !== $meridiem) {
            if ($hour < 1 || $hour > 12) {
                throw new UnreadableDate(Problem::NoSuchTime, $text);
            }

            $hour = $hour % 12 + ('pm' === $meridiem ? 12 : 0);
        }

        if ($hour > 23 || $minute > 59) {
            throw new UnreadableDate(Problem::NoSuchTime, $text);
        }

        return Word::time($hour, $minute);
    }

    private static function ordinal(int $day, string $text): Word
    {
        if ($day < 1 || $day > 31) {
            throw new UnreadableDate(Problem::NoSuchDate, $text);
        }

        return Word::ordinal($day);
    }

    private static function number(string $digits): Word
    {
        if (\strlen($digits) > 6) {
            throw new UnreadableDate(Problem::OutOfRange, $digits);
        }

        return Word::number((int) $digits);
    }

    /**
     * The longest phrase of the lexicon first; a word it does not know is cut at its dashes, or after its first
     * apostrophe ("l'été"), before it is refused.
     *
     * @param list<string> $pieces
     *
     * @return list<Token>
     */
    private static function words(array $pieces, Lexicon $lexicon): array
    {
        $tokens = [];

        while ([] !== $pieces) {
            for ($length = min($lexicon->longestPhrase, \count($pieces)); $length > 0; --$length) {
                $phrase = implode(' ', \array_slice($pieces, 0, $length));

                if (isset($lexicon->words[$phrase])) {
                    $tokens[] = new Token($lexicon->words[$phrase], $phrase);
                    $pieces = \array_slice($pieces, $length);

                    continue 2;
                }
            }

            $pieces = [...self::cut($pieces[0]), ...\array_slice($pieces, 1)];
        }

        return $tokens;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function cut(string $word): array
    {
        if (str_contains($word, '-')) {
            return explode('-', $word);
        }

        $apostrophe = strpos($word, "'");

        if (false === $apostrophe || $apostrophe === \strlen($word) - 1) {
            throw new UnreadableDate(Problem::UnknownWord, $word);
        }

        return [substr($word, 0, $apostrophe + 1), substr($word, $apostrophe + 1)];
    }
}
