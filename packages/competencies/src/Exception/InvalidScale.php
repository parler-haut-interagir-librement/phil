<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use InvalidArgumentException;

/**
 * A scale the library refuses, or a level a scale does not hold.
 */
final class InvalidScale extends InvalidArgumentException implements CompetenciesException
{
    public static function because(string $why): self
    {
        return new self(\sprintf('The scale is refused: %s.', $why));
    }

    public static function unknownLevel(string $scale, string $level): self
    {
        return new self(\sprintf('The scale "%s" holds no level "%s".', $scale, $level));
    }
}
