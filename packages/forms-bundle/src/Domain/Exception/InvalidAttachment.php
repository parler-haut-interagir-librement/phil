<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A file that cannot be attached to an entry.
 */
final class InvalidAttachment extends InvalidArgumentException implements FormsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
