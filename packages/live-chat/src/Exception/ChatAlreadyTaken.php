<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use DomainException;

/**
 * Another agent took the chat first.
 */
final class ChatAlreadyTaken extends DomainException implements LiveChatExceptionInterface
{
    public static function of(string $chat): self
    {
        return new self(\sprintf('The chat "%s" is already taken by another agent.', $chat));
    }
}
