<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeImmutable;

/**
 * The messages of a chat in the order they were sent, for the visitor who asks for them.
 */
final readonly class Transcript
{
    /**
     * @param list<TranscriptLine> $lines
     */
    public function __construct(
        public string $chat,
        public DateTimeImmutable $startedAt,
        public array $lines,
        public bool $truncated = false,
    ) {
    }
}
