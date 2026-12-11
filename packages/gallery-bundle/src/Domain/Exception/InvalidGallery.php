<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * An album, a photo or a rule given a value it cannot take, or asked for a change its state refuses.
 */
final class InvalidGallery extends InvalidArgumentException implements GalleryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
