<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a key, a title, a body, a link, a tag, a bound.
 */
final class InvalidForum extends InvalidArgumentException implements ForumExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
