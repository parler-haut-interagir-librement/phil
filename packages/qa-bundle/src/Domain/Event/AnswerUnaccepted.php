<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * An answer is no longer the accepted answer of its question. Identifiers only.
 */
final readonly class AnswerUnaccepted
{
    public function __construct(
        public string $answerId,
        public string $questionId,
        public string $by,
    ) {
    }
}
