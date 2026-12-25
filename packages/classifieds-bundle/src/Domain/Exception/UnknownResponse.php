<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use Phil\Listings\ResponseId;
use RuntimeException;

final class UnknownResponse extends RuntimeException implements ClassifiedsException
{
    public static function withId(ResponseId $id): self
    {
        return new self(\sprintf('No response has the identifier "%s".', $id->value));
    }
}
