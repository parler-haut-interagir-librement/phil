<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Exception;

use InvalidArgumentException;

/**
 * A setting, or a value read back from a store, that the library cannot work with.
 */
final class InvalidHeatmapValue extends InvalidArgumentException implements HeatmapsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
