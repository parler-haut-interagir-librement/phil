<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Twig;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * A moment on the clock of a resource, `2027-11-07 01:30`, with its offset from UTC when that clock shows the same time
 * twice, as it is put back.
 */
final class LocalTime
{
    /** How far a clock is put back, in seconds: an hour, or half of one on Lord Howe Island. */
    private const array SHIFTS = [1800, 3600];

    public static function text(DateTimeInterface $moment, DateTimeZone $zone): string
    {
        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone($zone);
        $text = $local->format('Y-m-d H:i');

        foreach (self::SHIFTS as $shift) {
            foreach ([-$shift, $shift] as $seconds) {
                if ($text === $local->setTimestamp($local->getTimestamp() + $seconds)->format('Y-m-d H:i')) {
                    return $text.' '.$local->format('P');
                }
            }
        }

        return $text;
    }
}
