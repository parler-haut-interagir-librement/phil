<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Domain\Repository;

use Phil\Assessment\Attempt\Attempt;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;

/**
 * Where the attempts are kept: each by identifier, with its assessment, its person, its number among the person's
 * attempts, its deadline and its end apart so that they are searched without reading every attempt.
 */
interface AttemptRepository
{
    /**
     * Adds the attempt as the person's `$sequence`-th at its assessment, the number their attempts read before it make
     * plus one. The store keeps one attempt per assessment, person and number, so of two requests that read the same
     * attempts and add one at once, only the first is kept.
     *
     * @param positive-int $sequence
     *
     * @return bool false when the person already has an attempt with this number: another request added it meanwhile
     */
    public function add(Attempt $attempt, int $sequence): bool;

    /**
     * Writes the attempt over the revision read.
     *
     * @return bool false when another write came first: the revision read is no longer the stored one
     */
    public function update(Attempt $attempt, int $revision): bool;

    public function find(string $id): ?StoredAttempt;

    /**
     * The attempts of a person at an assessment, the latest first, as the store holds them now: another request may
     * have added one since the last read.
     *
     * @return list<Attempt>
     *
     * @phpstan-impure
     */
    public function of(string $assessment, string $person): array;

    /**
     * The attempts of an assessment that ended, the latest first, 500 at most.
     *
     * @return list<Attempt>
     */
    public function ended(string $assessment, int $limit = 500): array;

    /**
     * Every attempt of a person, for the export of their data.
     *
     * @return list<Attempt>
     */
    public function ofPerson(string $person): array;

    public function eraseOfPerson(string $person): void;
}
