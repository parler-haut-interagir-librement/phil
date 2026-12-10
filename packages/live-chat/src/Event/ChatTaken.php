<?php

declare(strict_types=1);

namespace Phil\LiveChat\Event;

/**
 * Dispatched after an agent took a chat from the queue, with identifiers only: the queue of the others drops it.
 */
final readonly class ChatTaken
{
    public function __construct(
        public string $chat,
        public string $agent,
    ) {
    }
}
