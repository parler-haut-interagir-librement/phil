<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * An election was deleted with its candidacies and its ballot. Identifiers only.
 */
final readonly class ElectionDeleted
{
    public function __construct(
        public string $electionId,
        public string $scope,
    ) {
    }
}
