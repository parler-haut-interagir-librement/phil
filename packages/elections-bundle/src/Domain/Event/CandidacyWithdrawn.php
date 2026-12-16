<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * A candidate withdrew a candidacy before the ballot opened. Identifiers only.
 */
final readonly class CandidacyWithdrawn
{
    public function __construct(
        public string $electionId,
        public string $candidacyId,
    ) {
    }
}
