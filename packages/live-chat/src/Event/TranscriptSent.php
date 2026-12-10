<?php

declare(strict_types=1);

namespace Phil\LiveChat\Event;

/**
 * Dispatched after the transcript of a chat went to the address the visitor gave, which the event does not carry.
 */
final readonly class TranscriptSent
{
    public function __construct(
        public string $chat,
    ) {
    }
}
