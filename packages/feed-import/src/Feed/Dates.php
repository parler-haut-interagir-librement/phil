<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The dates of feeds, read into UTC: RFC 3339 and the W3C profile of ISO 8601 in Atom and Dublin Core, RFC 822 in
 * RSS, with the slips feeds make — a missing day name, a four-digit or two-digit year, a missing second, a zone
 * named or written as an offset. A date no rule reads, or that does not exist, is null rather than guessed.
 *
 * @internal
 */
final class Dates
{
    private const string ISO = '/^(\d{4})-(\d{2})-(\d{2})(?:[Tt ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?\s*([Zz]|[+-]\d{2}:?\d{2})?)?$/D';

    private const string RFC822 = '/^(?:[A-Za-z]{3,9},?\s+)?(\d{1,2})\s+([A-Za-z]{3})[A-Za-z]*\.?\s+(\d{2}|\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([A-Za-z]{1,5}|[+-]\d{4})?$/D';

    private const array MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const array ZONES = ['ut' => '+0000', 'utc' => '+0000', 'gmt' => '+0000', 'z' => '+0000', 'edt' => '-0400', 'est' => '-0500', 'cdt' => '-0500', 'cst' => '-0600', 'mdt' => '-0600', 'mst' => '-0700', 'pdt' => '-0700', 'pst' => '-0800'];

    private function __construct()
    {
    }

    public static function parse(?string $text): ?DateTimeImmutable
    {
        $text = trim((string) $text);

        if (1 === preg_match(self::ISO, $text, $iso, \PREG_UNMATCHED_AS_NULL)) {
            [, $year, $month, $day, $hour, $minute, $second, $zone] = $iso;

            return self::build((int) $year, (int) $month, (int) $day, (int) $hour, (int) $minute, (int) $second, $zone ?? 'Z');
        }

        if (1 === preg_match(self::RFC822, $text, $rfc, \PREG_UNMATCHED_AS_NULL) && isset(self::MONTHS[strtolower($rfc[2])])) {
            [, $day, $month, $year, $hour, $minute, $second, $zone] = $rfc;
            $number = (int) $year;

            if (2 === \strlen($year)) {
                $number += $number < 50 ? 2000 : 1900;
            }

            return self::build($number, self::MONTHS[strtolower($month)], (int) $day, (int) $hour, (int) $minute, (int) $second, $zone ?? 'Z');
        }

        return null;
    }

    private static function build(int $year, int $month, int $day, int $hour, int $minute, int $second, string $zone): ?DateTimeImmutable
    {
        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 60) {
            return null;
        }

        // A zone the patterns let through is a name, known or not, or a sign and four digits, a colon perhaps between.
        $digits = str_replace(':', '', $zone);
        $offset = self::ZONES[strtolower($zone)] ?? (is_numeric($digits) && substr($digits, 1, 2) < 24 && substr($digits, 3) < 60 ? $digits : '+0000');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s O', \sprintf('%04d-%02d-%02d %02d:%02d:%02d %s', $year, $month, $day, $hour, $minute, min(59, $second), $offset));

        return false === $date ? null : $date->setTimezone(new DateTimeZone('UTC'));
    }
}
