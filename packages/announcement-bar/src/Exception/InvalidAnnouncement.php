<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A value the library refuses: an identifier, a message, a link, dates, an audience or a visitor that is outside
 * its bounds or does not hold together.
 */
final class InvalidAnnouncement extends InvalidArgumentException implements AnnouncementBarExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
