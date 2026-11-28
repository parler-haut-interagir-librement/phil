<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A reading the library refuses: a state that breaks a rule of the model, a stored reading that is not the versioned
 * JSON form, or a reading of another story given where the story itself is expected. The message never repeats the
 * value of a variable.
 */
final class InvalidReading extends InvalidArgumentException implements StoryGraphException
{
    public static function because(string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The reading is refused: %s.', $why), 0, $previous);
    }

    public static function at(string $pointer, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The reading is refused at "%s": %s.', $pointer, $why), 0, $previous);
    }
}
