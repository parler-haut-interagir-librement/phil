<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * A candidate changed the name, the statement or the answers of a candidacy. Identifiers only.
 */
final readonly class CandidacyRevised
{
    public function __construct(
        public string $electionId,
        public string $candidacyId,
    ) {
    }
}
