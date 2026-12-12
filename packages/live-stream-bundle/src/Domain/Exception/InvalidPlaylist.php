<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * An HLS media playlist that does not read; the message names the line.
 */
final class InvalidPlaylist extends InvalidArgumentException implements LiveStreamException
{
    public static function atLine(int $line, string $reason): self
    {
        return new self(\sprintf('The playlist is invalid at line %d: %s.', $line, $reason));
    }

    public static function because(string $reason): self
    {
        return new self(\sprintf('The playlist is invalid: %s.', $reason));
    }
}
