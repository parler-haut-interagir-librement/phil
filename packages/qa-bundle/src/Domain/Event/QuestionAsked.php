<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A member asked a question in a section. Identifiers only.
 */
final readonly class QuestionAsked
{
    public function __construct(
        public string $questionId,
        public string $section,
        public string $author,
    ) {
    }
}
