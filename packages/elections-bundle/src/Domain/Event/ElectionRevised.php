<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * The title, the description, the seats, the questions or the schedule of an election changed. Identifiers only.
 */
final readonly class ElectionRevised
{
    public function __construct(
        public string $electionId,
    ) {
    }
}
