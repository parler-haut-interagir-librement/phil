<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Exception;

use InvalidArgumentException;
use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * A scene, an operation or a file that breaks the format or goes past a limit: what a participant sent is refused
 * whole, and the board stays as it was.
 */
final class InvalidWhiteboard extends InvalidArgumentException implements CollabWhiteboardException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function fromCanvas(InvalidCanvas $invalidCanvas): self
    {
        return new self($invalidCanvas->getMessage(), previous: $invalidCanvas);
    }
}
