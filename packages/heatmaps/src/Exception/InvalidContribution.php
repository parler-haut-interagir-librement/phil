<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Exception;

use InvalidArgumentException;

/**
 * What a browser sent is not a contribution, or goes past a limit: it is refused whole, and nothing is counted.
 */
final class InvalidContribution extends InvalidArgumentException implements HeatmapsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
