<?php

declare(strict_types=1);

namespace Phil\LiveChat\Exception;

use RuntimeException;

/**
 * The chat changed under every attempt to change it: too many requests touched it at once. Trying again is safe.
 */
final class ChatChanged extends RuntimeException implements LiveChatExceptionInterface
{
    public static function of(string $chat): self
    {
        return new self(\sprintf('The chat "%s" kept changing while it was being changed: try again.', $chat));
    }
}
