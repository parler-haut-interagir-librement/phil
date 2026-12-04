<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application\Exception;

use RuntimeException;

/**
 * A layout name that two sources give.
 */
final class ConflictingLayout extends RuntimeException implements FieldLayoutBundleExceptionInterface
{
    public static function givenTwice(string $name): self
    {
        return new self(\sprintf('Two sources give the layout "%s": a name belongs to one source only.', $name));
    }
}
