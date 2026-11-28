<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use InvalidArgumentException;

/**
 * A framework the library refuses: a competency, an association or an aggregation rule that breaks a rule of the
 * model, a tree that is not one, or bounds exceeded.
 */
final class InvalidFramework extends InvalidArgumentException implements CompetenciesException
{
    public static function because(string $why): self
    {
        return new self(\sprintf('The competency framework is refused: %s.', $why));
    }
}
