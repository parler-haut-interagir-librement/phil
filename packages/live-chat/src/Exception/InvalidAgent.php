<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use InvalidArgumentException;

/**
 * The agent named is refused: it is named like a visitor, or a chat is transferred to the agent who holds it.
 */
final class InvalidAgent extends InvalidArgumentException implements LiveChatExceptionInterface
{
    public static function namedLikeAVisitor(string $prefix): self
    {
        return new self(\sprintf('An agent identifier never starts with "%s", the prefix of the visitors.', $prefix));
    }

    public static function sameAgent(): self
    {
        return new self('A chat is transferred to another agent than the one who holds it.');
    }
}
