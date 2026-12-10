<?php

declare(strict_types=1);

namespace Phil\LiveChat\Event;

/**
 * Dispatched after a chat closed, with identifiers only: `$by` is `visitor`, `agent`, or `idle` when nobody wrote for too long.
 */
final readonly class ChatClosed
{
    public function __construct(
        public string $chat,
        public string $by,
    ) {
    }
}
