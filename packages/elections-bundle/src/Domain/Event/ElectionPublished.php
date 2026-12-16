<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * The result of an election was published. The candidacies elected are named, in the order of their election, so that
 * the application gives their members the role. Identifiers only.
 */
final readonly class ElectionPublished
{
    /**
     * @param list<string> $electedCandidacyIds
     */
    public function __construct(
        public string $electionId,
        public array $electedCandidacyIds,
    ) {
    }
}
