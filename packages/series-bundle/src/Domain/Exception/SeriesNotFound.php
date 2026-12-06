<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Exception;

use RuntimeException;

/**
 * No series, season or entry goes by the identifier given, in the series given.
 */
final class SeriesNotFound extends RuntimeException implements SeriesExceptionInterface
{
    public static function series(string $id): self
    {
        return new self(\sprintf('No series goes by "%s".', self::shown($id)));
    }

    public static function season(string $id): self
    {
        return new self(\sprintf('No season of the series goes by "%s".', self::shown($id)));
    }

    public static function entry(string $id): self
    {
        return new self(\sprintf('No entry of the series goes by "%s".', self::shown($id)));
    }

    public static function target(string $key): self
    {
        return new self(\sprintf('The series holds no entry for "%s".', mb_scrub(mb_substr($key, 0, 80))));
    }

    private static function shown(string $id): string
    {
        return mb_scrub(mb_substr($id, 0, 40));
    }
}
