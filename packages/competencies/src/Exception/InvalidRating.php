<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use InvalidArgumentException;

/**
 * A rating or a claim of prior learning the library refuses. The message never repeats the identifier of a person.
 */
final class InvalidRating extends InvalidArgumentException implements CompetenciesException
{
    public static function because(string $why): self
    {
        return new self(\sprintf('The rating is refused: %s.', $why));
    }
}
