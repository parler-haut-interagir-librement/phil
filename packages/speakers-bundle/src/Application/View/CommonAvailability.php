<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;

/**
 * When the speakers of a talk are all available.
 */
final readonly class CommonAvailability
{
    /**
     * @param list<string> $unanswered the speakers who have not said when they are available
     */
    public function __construct(
        public AvailabilityWindows $windows,
        public array $unanswered,
    ) {
    }
}
