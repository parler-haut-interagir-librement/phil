<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A member answered a question. Identifiers only.
 */
final readonly class AnswerPosted
{
    public function __construct(
        public string $answerId,
        public string $questionId,
        public string $author,
    ) {
    }
}
