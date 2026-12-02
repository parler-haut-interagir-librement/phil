<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A question was deleted with its answers and votes. Identifiers only.
 */
final readonly class QuestionDeleted
{
    public function __construct(
        public string $questionId,
        public string $section,
        public string $by,
    ) {
    }
}
