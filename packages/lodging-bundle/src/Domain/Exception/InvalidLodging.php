<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A room, a stay or a request the bundle refuses as given: the message says what is wrong, never whose data it is.
 */
final class InvalidLodging extends InvalidArgumentException implements LodgingException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
