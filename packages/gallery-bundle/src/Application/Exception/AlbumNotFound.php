<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Exception;

use Phil\GalleryBundle\Domain\Exception\GalleryException;
use RuntimeException;

/**
 * No album with that identifier, or none the viewer may see: the two are told apart to no one.
 */
final class AlbumNotFound extends RuntimeException implements GalleryException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No album "%s".', mb_scrub(mb_substr($id, 0, 64))));
    }
}
