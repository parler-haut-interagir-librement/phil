<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Exception;

use LogicException;

/**
 * A change the board refuses: an identifier it already holds or does not know, an announcement placed both before
 * and after another, or a board beyond its size limit.
 */
final class InvalidPlacement extends LogicException implements AnnouncementBarExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
