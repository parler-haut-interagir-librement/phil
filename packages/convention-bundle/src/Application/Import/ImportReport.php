<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Import;

use Phil\ConventionBundle\Domain\ValueObject\Session;

/**
 * What an import did, for the organisers to review: nothing already in the programme is overwritten or removed.
 */
final readonly class ImportReport
{
    /**
     * @param list<Session>         $created   the sessions scheduled from the import
     * @param list<Session>         $unchanged the sessions already imported as they still are
     * @param list<Session>         $changed   the sessions imported before that the platform now gives otherwise, kept
     *                                         as they are here
     * @param list<Session>         $missing   the sessions imported before that the platform no longer gives, kept
     * @param array<string, string> $refused   why the programme refused a session, by source
     * @param array<string, string> $skipped   why the reader left a session out, by source or position
     */
    public function __construct(
        public array $created = [],
        public array $unchanged = [],
        public array $changed = [],
        public array $missing = [],
        public array $refused = [],
        public array $skipped = [],
    ) {
    }
}
