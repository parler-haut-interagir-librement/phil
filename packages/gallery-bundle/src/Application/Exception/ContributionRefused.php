<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Exception;

use Phil\GalleryBundle\Domain\Exception\GalleryException;
use RuntimeException;

/**
 * A contribution the album does not take from this member, or one its screen refused.
 */
final class ContributionRefused extends RuntimeException implements GalleryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
