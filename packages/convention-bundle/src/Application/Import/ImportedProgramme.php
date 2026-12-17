<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Import;

/**
 * What a reader made of another platform's programme: the sessions it read, and those it left out with the reason.
 */
final readonly class ImportedProgramme
{
    /**
     * @param string                $prefix   the start of the sources of this platform, `tabletop.events:`
     * @param list<ImportedSession> $sessions
     * @param array<string, string> $skipped  the reason each was left out, by source, or by position when it had none
     */
    public function __construct(
        public string $prefix,
        public array $sessions,
        public array $skipped = [],
    ) {
    }
}
