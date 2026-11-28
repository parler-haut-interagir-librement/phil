<?php

declare(strict_types=1);

namespace Phil\PeerReview\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Instants are kept in UTC, so that two stores, or a store and a test, compare them alike.
 *
 * @internal
 */
final class Utc
{
    public static function of(DateTimeInterface $instant): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('UTC'));
    }
}
