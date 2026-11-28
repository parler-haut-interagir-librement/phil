<?php

declare(strict_types=1);

namespace Phil\Competencies\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A CSV file or a CASE package the library refuses, whole: what is wrong, and the line of the file or the JSON Pointer
 * of the member at fault when there is one.
 */
final class InvalidImport extends InvalidArgumentException implements CompetenciesException
{
    public static function because(string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The import is refused: %s.', $why), 0, $previous);
    }

    public static function atLine(int $line, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The import is refused at line %d: %s.', $line, $why), 0, $previous);
    }

    public static function at(string $pointer, string $why): self
    {
        return new self(\sprintf('The import is refused at "%s": %s.', $pointer, $why));
    }
}
