<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use InvalidArgumentException;

/**
 * An answer a question cannot read: not of its shape, too long, or naming a choice it does not have. The reason is a
 * short code a screen translates, such as `answer.unknown_choice`; it never repeats the answer.
 */
final class InvalidAnswer extends InvalidArgumentException implements AssessmentException
{
    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The answer is refused: %s.', $reason));
    }

    public static function because(string $reason): self
    {
        return new self('answer.'.$reason);
    }
}
