<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Exception;

use RuntimeException;

/**
 * The change asked would break a rule of the series as it stands: too many entries or seasons, or a season removed
 * while it still holds entries.
 */
final class SeriesRuleBroken extends RuntimeException implements SeriesExceptionInterface
{
    public static function tooManyEntries(int $limit): self
    {
        return new self(\sprintf('A series holds at most %d entries.', $limit));
    }

    public static function tooManySeasons(int $limit): self
    {
        return new self(\sprintf('A series holds at most %d seasons.', $limit));
    }

    public static function seasonNotEmpty(): self
    {
        return new self('Only an empty season is removed: move or remove its entries first.');
    }
}
