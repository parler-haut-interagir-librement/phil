<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use InvalidArgumentException;

/**
 * A learning plan or a template the library refuses, or one read against a framework it does not belong to. The
 * message never repeats the identifier of a person.
 */
final class InvalidPlan extends InvalidArgumentException implements CompetenciesException
{
    public static function because(string $why): self
    {
        return new self(\sprintf('The learning plan is refused: %s.', $why));
    }
}
