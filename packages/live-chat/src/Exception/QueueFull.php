<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use OverflowException;

/**
 * As many chats wait for an agent as the limits allow: the visitor is asked to come back later.
 */
final class QueueFull extends OverflowException implements LiveChatExceptionInterface
{
    public static function of(int $limit): self
    {
        return new self(\sprintf('%d chats wait for an agent, the most the queue holds.', $limit));
    }
}
