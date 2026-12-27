<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * An object the site did not publish, or deleted, that is to be changed or deleted.
 */
final class UnknownObject extends InvalidArgumentException implements ActivitypubException
{
    public static function at(string $id): self
    {
        return new self(\sprintf('No object is published at "%s".', $id));
    }
}
