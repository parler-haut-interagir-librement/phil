<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Exception;

use RuntimeException;

/**
 * A layout that no source gives.
 */
final class UnknownLayout extends RuntimeException implements FieldLayoutBundleExceptionInterface
{
    public static function named(string $name): self
    {
        return new self(\sprintf('No source gives the layout "%s".', $name));
    }
}
