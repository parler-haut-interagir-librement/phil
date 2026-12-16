<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * A manager disqualified a candidacy, with a public reason, before the ballot opened. Identifiers only.
 */
final readonly class CandidacyDisqualified
{
    public function __construct(
        public string $electionId,
        public string $candidacyId,
    ) {
    }
}
