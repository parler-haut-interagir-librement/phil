<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Application;

/**
 * A question as its giver or its receiver reads it: never who asked it.
 */
final readonly class QuestionView
{
    public function __construct(
        public string $id,
        public string $question,
        public ?string $answer,
    ) {
    }
}
