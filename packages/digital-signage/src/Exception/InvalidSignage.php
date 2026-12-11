<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Exception;

use InvalidArgumentException;

/**
 * A screen, an announcement or a post built with a value outside its bounds: a mistake of the application.
 */
final class InvalidSignage extends InvalidArgumentException implements DigitalSignageException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
