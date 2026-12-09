<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Store;

use DateTimeInterface;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * A period written as its two bounds with their offsets, the same period giving the same key in every process.
 *
 * @internal
 */
final class ScheduledRunKey
{
    private function __construct()
    {
    }

    public static function of(Period $period): string
    {
        return $period->start->format(DateTimeInterface::RFC3339).'/'.$period->end->format(DateTimeInterface::RFC3339);
    }
}
