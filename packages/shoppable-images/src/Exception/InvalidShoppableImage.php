<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Exception;

use InvalidArgumentException;

/**
 * A shoppable image, one of its hotspots or a product card that cannot be shown as given.
 */
final class InvalidShoppableImage extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
