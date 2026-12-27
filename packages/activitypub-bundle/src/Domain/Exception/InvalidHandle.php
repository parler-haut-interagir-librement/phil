<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use InvalidArgumentException;

final class InvalidHandle extends InvalidArgumentException implements ActivitypubException
{
    public static function of(string $handle): self
    {
        return new self(\sprintf('"%s" is not a handle of the form name@host.', $handle));
    }
}
