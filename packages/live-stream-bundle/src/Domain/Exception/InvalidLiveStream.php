<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A stream, a channel or a caption setting given a value it cannot take, or a change its state refuses.
 */
final class InvalidLiveStream extends InvalidArgumentException implements LiveStreamException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
