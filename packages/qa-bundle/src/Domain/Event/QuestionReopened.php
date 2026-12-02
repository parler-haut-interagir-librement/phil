<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A moderator reopened a closed question. Identifiers only.
 */
final readonly class QuestionReopened
{
    public function __construct(
        public string $questionId,
        public string $by,
    ) {
    }
}
