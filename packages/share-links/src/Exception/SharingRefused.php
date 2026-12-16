<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Exception;

use DomainException;

/**
 * A link that cannot be created or changed: sharing is turned off for the resource or a container above it, or the
 * link is unknown.
 */
final class SharingRefused extends DomainException implements ShareLinksException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The sharing is refused: %s.', $reason));
    }
}
