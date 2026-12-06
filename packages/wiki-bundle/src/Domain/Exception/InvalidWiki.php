<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a wiki, a title, a slug, a member, a content, a bound.
 */
final class InvalidWiki extends InvalidArgumentException implements WikiExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
