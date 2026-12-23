<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Exception;

use InvalidArgumentException;

/**
 * A note, a locale, a member, a transport or a page size the library refuses.
 */
final class InvalidReleaseNote extends InvalidArgumentException implements ReleaseNotesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
