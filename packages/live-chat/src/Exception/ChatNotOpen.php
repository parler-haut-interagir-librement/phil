<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use DomainException;

/**
 * The chat does not take this step in its state: it is closed, or an agent writes in it before taking it.
 */
final class ChatNotOpen extends DomainException implements LiveChatExceptionInterface
{
    public static function closed(string $chat): self
    {
        return new self(\sprintf('The chat "%s" is closed.', $chat));
    }

    public static function notTaken(string $chat): self
    {
        return new self(\sprintf('The chat "%s" waits for an agent: take it first.', $chat));
    }
}
