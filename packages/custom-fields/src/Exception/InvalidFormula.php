<?php

declare(strict_types=1);

namespace Phil\CustomFields\Exception;

use InvalidArgumentException;

/**
 * A formula that does not parse: an unknown character or function, a missing operand or parenthesis, a wrong number of
 * arguments, more bytes, nodes or nesting than a formula may have.
 *
 * `offset` is the byte of the formula where the parser stopped, so that an editor puts the cursor there.
 */
final class InvalidFormula extends InvalidArgumentException implements CustomFieldsExceptionInterface
{
    public function __construct(
        string $message,
        public readonly int $offset,
    ) {
        parent::__construct($message);
    }

    public static function at(int $offset, string $reason): self
    {
        return new self(\sprintf('%s (at byte %d)', $reason, $offset), $offset);
    }
}
