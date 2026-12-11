<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Fixtures;

use Override;
use Phil\Assessment\Attempt\Attempt;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;

/**
 * The attempts of another repository, whose next updates are refused as if other requests wrote first.
 */
final class RefusingAttemptRepository implements AttemptRepository
{
    public int $refusals = 0;

    public function __construct(
        private readonly AttemptRepository $inner,
    ) {
    }

    #[Override]
    public function add(Attempt $attempt, int $sequence): bool
    {
        return $this->inner->add($attempt, $sequence);
    }

    #[Override]
    public function update(Attempt $attempt, int $revision): bool
    {
        if ($this->refusals > 0) {
            --$this->refusals;

            return false;
        }

        return $this->inner->update($attempt, $revision);
    }

    #[Override]
    public function find(string $id): ?StoredAttempt
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function of(string $assessment, string $person): array
    {
        return $this->inner->of($assessment, $person);
    }

    #[Override]
    public function ended(string $assessment, int $limit = 500): array
    {
        return $this->inner->ended($assessment, $limit);
    }

    #[Override]
    public function ofPerson(string $person): array
    {
        return $this->inner->ofPerson($person);
    }

    #[Override]
    public function eraseOfPerson(string $person): void
    {
        $this->inner->eraseOfPerson($person);
    }
}
