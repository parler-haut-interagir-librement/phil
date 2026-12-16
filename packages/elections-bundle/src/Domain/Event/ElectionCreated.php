<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * An election was created as a draft, in a scope. Identifiers only.
 */
final readonly class ElectionCreated
{
    public function __construct(
        public string $electionId,
        public string $scope,
    ) {
    }
}
