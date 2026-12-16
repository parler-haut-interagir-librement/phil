<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Event;

/**
 * An election was cancelled before its result was published; its ballot, if it was open, is deleted. Identifiers only.
 */
final readonly class ElectionCancelled
{
    public function __construct(
        public string $electionId,
    ) {
    }
}
