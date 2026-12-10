<?php

declare(strict_types=1);

namespace Phil\LiveChat\Event;

/**
 * Dispatched after a visitor opened a chat, with identifiers only; `$offline` when nobody answers at that hour.
 */
final readonly class ChatRequested
{
    public function __construct(
        public string $chat,
        public string $visitor,
        public bool $offline,
    ) {
    }
}
