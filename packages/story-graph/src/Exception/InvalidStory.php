<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A story the library refuses, whole: a node, a choice, an effect or a variable that breaks a rule of the model, a
 * choice towards a node the story does not hold, or a stored form that is not the versioned JSON form. The message
 * names the place at fault — a node, a choice, or the JSON Pointer of a member — never the text of a body.
 */
final class InvalidStory extends InvalidArgumentException implements StoryGraphException
{
    public static function because(string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The story is refused: %s.', $why), 0, $previous);
    }

    public static function at(string $pointer, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The story is refused at "%s": %s.', $pointer, $why), 0, $previous);
    }
}
