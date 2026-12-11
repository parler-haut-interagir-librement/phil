<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use InvalidArgumentException;

/**
 * A question, a stimulus, an assessment or one of their parts that breaks a rule of its kind; the message says which.
 */
final class InvalidQuestion extends InvalidArgumentException implements AssessmentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
