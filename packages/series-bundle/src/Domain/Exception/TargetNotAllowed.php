<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Exception;

use RuntimeException;

/**
 * A target cannot go where it was given: its type is not one the application accepts, it is already in the series,
 * or a reading names a target that no series holds.
 */
final class TargetNotAllowed extends RuntimeException implements SeriesExceptionInterface
{
    public static function type(string $type): self
    {
        return new self(\sprintf('The targets of type "%s" are not put in series.', $type));
    }

    public static function alreadyInSeries(string $key): self
    {
        return new self(\sprintf('The series already holds "%s": a target appears once in a series.', self::shown($key)));
    }

    public static function inNoSeries(string $key): self
    {
        return new self(\sprintf('No series holds "%s": a reading is kept only for a target of a series.', self::shown($key)));
    }

    private static function shown(string $key): string
    {
        return mb_scrub(mb_substr($key, 0, 80));
    }
}
