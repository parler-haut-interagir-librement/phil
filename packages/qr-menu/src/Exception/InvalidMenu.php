<?php

declare(strict_types=1);

namespace Phil\QrMenu\Exception;

use InvalidArgumentException;

/**
 * A menu, a spot or a stored menu that breaks a rule; the message names where.
 */
final class InvalidMenu extends InvalidArgumentException implements QrMenuException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The menu is invalid: %s.', $reason)
            : \sprintf('The menu is invalid at %s: %s.', $path, $reason));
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
