<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Exception;

use Phil\GalleryBundle\Domain\Exception\GalleryException;
use RuntimeException;

/**
 * A member who may see an album but not do what they asked: edit it, or add to it.
 */
final class AccessDenied extends RuntimeException implements GalleryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
