<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Exception;

use Phil\GalleryBundle\Domain\Exception\GalleryException;
use RuntimeException;

final class PhotoNotFound extends RuntimeException implements GalleryException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No photo "%s".', mb_scrub(mb_substr($id, 0, 64))));
    }
}
