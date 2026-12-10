<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Store;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * A period written as its two bounds with their offsets, then the moment the run was due, in UTC, when it has one: the
 * same run giving the same key in every process, whatever the time zone of the worker that read its trigger.
 *
 * @internal
 */
final class ScheduledRunKey
{
    private function __construct()
    {
    }

    public static function of(Period $period, ?DateTimeImmutable $dueAt): string
    {
        $key = $period->start->format(DateTimeInterface::RFC3339).'/'.$period->end->format(DateTimeInterface::RFC3339);

        if (!$dueAt instanceof DateTimeImmutable) {
            return $key;
        }

        return $key.'@'.$dueAt->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::RFC3339);
    }
}
