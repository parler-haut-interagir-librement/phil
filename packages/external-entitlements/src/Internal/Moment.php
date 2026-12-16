<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Phil\ExternalEntitlements\Exception\InvalidPayload;

/**
 * Moments as platforms write them, and the months a pledge pays for.
 *
 * @internal
 */
final class Moment
{
    /**
     * An RFC 3339 moment, in UTC. The pattern comes first: PHP's parser also takes "tomorrow" and "+1 year".
     */
    public static function parse(string $moment, string $path): DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $moment)) {
            throw InvalidPayload::at($path, 'not an RFC 3339 moment');
        }

        try {
            $parsed = new DateTimeImmutable($moment);
        } catch (Exception) {
            throw InvalidPayload::at($path, 'not an RFC 3339 moment');
        }

        // PHP rolls 2026-02-30 over to March: a date it changed is not the one the platform wrote.
        if ($parsed->format('Y-m-d') !== substr($moment, 0, 10)) {
            throw InvalidPayload::at($path, 'not a calendar date');
        }

        return $parsed->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The moment `$months` later, on the same day or the last day of a shorter month: a pledge charged on
     * 31 January pays through 28 or 29 February, not 3 March.
     */
    public static function addMonths(DateTimeImmutable $moment, int $months): DateTimeImmutable
    {
        $first = $moment->modify('first day of this month')->modify(\sprintf('+%d months', $months));
        $day = min((int) $moment->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }
}
