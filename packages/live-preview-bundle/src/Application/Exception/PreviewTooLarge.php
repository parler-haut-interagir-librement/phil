<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Exception;

use RuntimeException;

/**
 * More input than a preview reads, or a page longer than it shows.
 */
final class PreviewTooLarge extends RuntimeException implements LivePreviewException
{
    public static function input(int $maxBytes): self
    {
        return new self(\sprintf('A preview reads %d bytes at most.', $maxBytes));
    }

    public static function fields(int $maxFields): self
    {
        return new self(\sprintf('A preview reads %d fields at most.', $maxFields));
    }

    public static function page(int $maxBytes): self
    {
        return new self(\sprintf('A preview shows a page of %d bytes at most.', $maxBytes));
    }
}
