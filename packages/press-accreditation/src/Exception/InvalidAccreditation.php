<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Exception;

use InvalidArgumentException;

/**
 * A request, a desk, a part of them or a stored desk that breaks a rule; the message names where, never whose data
 * it is.
 */
final class InvalidAccreditation extends InvalidArgumentException implements PressAccreditationException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The accreditation is invalid: %s.', $reason)
            : \sprintf('The accreditation is invalid at %s: %s.', $path, $reason));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }

    public static function because(string $reason): self
    {
        return new self('', $reason);
    }
}
