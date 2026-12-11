<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Exception;

use OutOfBoundsException;

/**
 * A change or a lookup that names a member, an expense or a settlement the group lacks.
 */
final class UnknownEntry extends OutOfBoundsException implements ExpenseSplitException
{
    public function __construct(
        public readonly string $kind,
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The group has no %s "%s".', $kind, $id));
    }

    public static function member(string $id): self
    {
        return new self('member', $id);
    }

    public static function expense(string $id): self
    {
        return new self('expense', $id);
    }

    public static function settlement(string $id): self
    {
        return new self('settlement', $id);
    }
}
