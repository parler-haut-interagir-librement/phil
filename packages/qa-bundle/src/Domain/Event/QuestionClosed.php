<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A moderator closed a question; the reason is a value of CloseReason, and a duplicate names its canonical question.
 * Identifiers only.
 */
final readonly class QuestionClosed
{
    public function __construct(
        public string $questionId,
        public string $by,
        public string $reason,
        public ?string $duplicateOf,
    ) {
    }
}
