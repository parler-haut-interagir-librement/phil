<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Domain\Exception;

use Throwable;

/**
 * The storage failed: what was asked may work later, where a missing file or a refused key never will.
 */
final class MediaStorageFailed extends InvalidMedia
{
    public static function on(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
