<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Exception;

use RuntimeException;

/**
 * The event, the ride, the request or the person waiting does not exist, or is not open to who asks: the two are never
 * told apart.
 */
final class NotFound extends RuntimeException implements CarpoolException
{
    public static function of(string $what): self
    {
        return new self(\sprintf('No such %s.', $what));
    }
}
