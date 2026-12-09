<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

use Phil\SmsBundle\Domain\Exception\InvalidSms;

/**
 * Counts the segments of a text as the networks bill them: GSM-7 holds 160 septets in one segment and 153 in each of a
 * concatenated text, UCS-2 holds 70 code units and 67. A character of the GSM extension table, or a surrogate pair of
 * UTF-16, is never split between two segments.
 */
final class Segments
{
    /**
     * The longest text counted, in characters: well beyond the longest text a network concatenates.
     */
    public const int MAX_LENGTH = 10_000;

    private const string BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const string EXTENSION = "\f^{}\\[~]|€";

    public static function count(string $text): SegmentCount
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidSms::because('The text is not UTF-8.');
        }

        if (mb_strlen($text, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidSms::because(\sprintf('The text is longer than %d characters.', self::MAX_LENGTH));
        }

        $characters = mb_str_split($text, 1, 'UTF-8');
        $triggers = [];

        foreach ($characters as $character) {
            if (!str_contains(self::BASIC, $character) && !str_contains(self::EXTENSION, $character)) {
                $triggers[$character] = $character;
            }
        }

        $encoding = [] === $triggers ? Encoding::Gsm7 : Encoding::Ucs2;
        $costs = array_map(static fn (string $character): int => self::cost($character, $encoding), $characters);
        $units = array_sum($costs);

        return new SegmentCount($encoding, $units, self::segments($costs, $units, $encoding), array_values($triggers));
    }

    private static function cost(string $character, Encoding $encoding): int
    {
        if (Encoding::Ucs2 === $encoding) {
            return \strlen($character) > 3 ? 2 : 1;
        }

        return str_contains(self::EXTENSION, $character) ? 2 : 1;
    }

    /**
     * @param list<int> $costs
     */
    private static function segments(array $costs, int $units, Encoding $encoding): int
    {
        if ($units <= $encoding->singleSegment()) {
            return [] === $costs ? 0 : 1;
        }

        $segments = 1;
        $filled = 0;

        foreach ($costs as $cost) {
            if ($filled + $cost > $encoding->concatenatedSegment()) {
                ++$segments;
                $filled = 0;
            }

            $filled += $cost;
        }

        return $segments;
    }
}
