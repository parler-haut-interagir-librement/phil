<?php

declare(strict_types=1);

namespace Phil\EasyRead\Exception;

use InvalidArgumentException;

/**
 * A value out of its bounds: an identifier, a locale, a fingerprint, the audience, a text or a justification. The
 * message says which bound, never the value.
 */
final class InvalidVersion extends InvalidArgumentException implements EasyReadExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
