<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Domain\Exception;

use InvalidArgumentException;
use Throwable;

final class InvalidSearch extends InvalidArgumentException implements SearchException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
