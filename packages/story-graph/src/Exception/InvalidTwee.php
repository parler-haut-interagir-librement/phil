<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A Twee 3 source the reader refuses, whole, with the line at fault when there is one; or a story the writer cannot
 * express in Twee without changing what it says.
 */
final class InvalidTwee extends InvalidArgumentException implements StoryGraphException
{
    public static function because(string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The Twee source is refused: %s.', $why), 0, $previous);
    }

    public static function atLine(int $line, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The Twee source is refused at line %d: %s.', $line, $why), 0, $previous);
    }

    public static function cannotWrite(string $why): self
    {
        return new self(\sprintf('The story cannot be written as Twee: %s.', $why));
    }
}
