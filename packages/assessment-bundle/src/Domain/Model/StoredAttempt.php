<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Domain\Model;

use Phil\Assessment\Attempt\Attempt;

/**
 * An attempt as its storage keeps it, with the revision a write compares, so that two requests changing the same
 * attempt at once never overwrite each other.
 */
final class StoredAttempt
{
    public function __construct(
        public readonly Attempt $attempt,
        public readonly int $revision,
    ) {
    }
}
