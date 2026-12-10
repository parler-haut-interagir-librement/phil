<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use DomainException;

/**
 * The agent is not the one the chat is assigned to: only that agent writes in it, transfers it or closes it.
 */
final class NotAssigned extends DomainException implements LiveChatExceptionInterface
{
    public static function of(string $chat): self
    {
        return new self(\sprintf('The chat "%s" is assigned to another agent.', $chat));
    }
}
