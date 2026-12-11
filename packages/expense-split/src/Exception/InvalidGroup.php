<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Exception;

use InvalidArgumentException;

/**
 * A group, a part of it or a stored group that breaks a rule; the message names where.
 */
final class InvalidGroup extends InvalidArgumentException implements ExpenseSplitException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The group is invalid: %s.', $reason)
            : \sprintf('The group is invalid at %s: %s.', $path, $reason));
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
