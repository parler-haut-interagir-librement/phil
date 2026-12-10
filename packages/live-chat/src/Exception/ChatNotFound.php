<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use OutOfBoundsException;

/**
 * No chat has this identifier, or the visitor's token does not open it: the two read the same, so that a wrong token
 * says nothing of the chats that exist.
 */
final class ChatNotFound extends OutOfBoundsException implements LiveChatExceptionInterface
{
    public static function create(): self
    {
        return new self('No chat matches this identifier and this token.');
    }
}
