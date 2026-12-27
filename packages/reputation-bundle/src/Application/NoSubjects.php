<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Override;
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;

/**
 * Hides every contribution, until the application says which ones a reader may see.
 */
final readonly class NoSubjects implements SubjectDirectoryInterface
{
    #[Override]
    public function visibleTo(string $reader, array $subjects): array
    {
        return [];
    }
}
