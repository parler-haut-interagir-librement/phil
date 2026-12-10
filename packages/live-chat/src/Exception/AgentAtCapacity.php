<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use OverflowException;

/**
 * The agent already answers as many chats at once as the limits allow.
 */
final class AgentAtCapacity extends OverflowException implements LiveChatExceptionInterface
{
    public static function of(int $limit): self
    {
        return new self(\sprintf('The agent already answers %d chats, the most one agent answers at once.', $limit));
    }
}
