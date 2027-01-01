<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use ValueError;

/**
 * The moment a `datetime-local` field gives, in the time zone of the administration.
 *
 * In the hour that repeats when the clocks go back, it is the first passage: PHP takes the first one in Toronto and the
 * second one in Paris, London or Lord Howe. The hour the clocks skip is no moment.
 *
 * @internal
 */
final readonly class LocalMoment
{
    public const string FORMAT = 'Y-m-d\TH:i';

    public static function read(string $text, DateTimeZone $zone): ?DateTimeImmutable
    {
        $text = trim($text);

        try {
            $parsed = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $text, $zone);
        } catch (ValueError) {
            // A null byte in the text.
            return null;
        }

        if (!$parsed instanceof DateTimeImmutable || $parsed->format(self::FORMAT) !== $text) {
            return null;
        }

        $wall = $parsed->getTimestamp() + $parsed->getOffset();
        // Around the hour that repeats, the offset of the day before is the one of its first passage.
        $before = $zone->getOffset(new DateTimeImmutable('@'.($wall - 86_400)));
        $first = new DateTimeImmutable('@'.($wall - $before))->setTimezone($zone);

        return $first < $parsed && $first->format(self::FORMAT) === $text ? $first : $parsed;
    }
}
