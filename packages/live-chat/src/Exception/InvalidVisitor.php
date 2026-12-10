<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use InvalidArgumentException;

/**
 * What a visitor gave is refused: a name too long, an address that is not one. The refused value is not repeated.
 */
final class InvalidVisitor extends InvalidArgumentException implements LiveChatExceptionInterface
{
    public static function name(int $maxLength): self
    {
        return new self(\sprintf('A visitor name holds at most %d characters.', $maxLength));
    }

    public static function address(): self
    {
        return new self('The transcript is sent to one valid email address of at most 254 characters.');
    }
}
