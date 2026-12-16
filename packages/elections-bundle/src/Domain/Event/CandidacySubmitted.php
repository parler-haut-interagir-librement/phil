<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * A member stood for the seats of an election. Identifiers only.
 */
final readonly class CandidacySubmitted
{
    public function __construct(
        public string $electionId,
        public string $candidacyId,
    ) {
    }
}
