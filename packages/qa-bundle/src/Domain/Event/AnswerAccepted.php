<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * An answer was accepted as the best answer of its question. Identifiers only.
 */
final readonly class AnswerAccepted
{
    public function __construct(
        public string $answerId,
        public string $questionId,
        public string $by,
    ) {
    }
}
