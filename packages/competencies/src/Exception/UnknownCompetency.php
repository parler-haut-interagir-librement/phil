<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use OutOfBoundsException;

/**
 * A competency asked of a framework, or of the proficiencies read against it, that it does not hold.
 */
final class UnknownCompetency extends OutOfBoundsException implements CompetenciesException
{
    public static function in(string $framework, string $competency): self
    {
        return new self(\sprintf('The framework "%s" holds no competency "%s".', $framework, $competency));
    }
}
