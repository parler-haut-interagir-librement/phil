<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Exception;

use InvalidArgumentException;

/**
 * A text the reader does not read as a date: it says why, and which piece of the text, rather than guess.
 */
final class UnreadableDate extends InvalidArgumentException implements NaturalDatesException
{
    public function __construct(
        public readonly Problem $problem,
        public readonly string $fragment = '',
    ) {
        parent::__construct('' === $fragment
            ? \sprintf('The text is not read as a date: %s.', $problem->value)
            : \sprintf('The text is not read as a date: %s at "%s".', $problem->value, $fragment));
    }
}
