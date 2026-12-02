<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * An answer was deleted with its votes. Identifiers only.
 */
final readonly class AnswerDeleted
{
    public function __construct(
        public string $answerId,
        public string $questionId,
        public string $by,
    ) {
    }
}
