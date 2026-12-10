<?php

declare(strict_types=1);

namespace Phil\LiveChat\Event;

/**
 * Dispatched after an agent handed a chat to another, who is now its only agent, with identifiers only.
 */
final readonly class ChatTransferred
{
    public function __construct(
        public string $chat,
        public string $from,
        public string $to,
    ) {
    }
}
