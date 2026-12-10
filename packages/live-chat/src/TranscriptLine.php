<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeImmutable;

/**
 * A message of a transcript: who wrote it, when, and its text, null when it was erased.
 */
final readonly class TranscriptLine
{
    public function __construct(
        public Speaker $speaker,
        public DateTimeImmutable $at,
        public ?string $body,
    ) {
    }
}
