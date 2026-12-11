<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A calendar day read from a source, `YYYY-MM-DD`, at midnight UTC.
 *
 * @internal
 */
final class Day
{
    /**
     * The day, or `null` when the text is not a real one: `2026-02-30` is not rolled over to March.
     */
    public static function read(mixed $text): ?DateTimeImmutable
    {
        if (!\is_string($text)) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));

        return false !== $day && $day->format('Y-m-d') === $text ? $day : null;
    }
}
