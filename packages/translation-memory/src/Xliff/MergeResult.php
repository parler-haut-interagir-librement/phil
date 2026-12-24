<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Xliff;

use Phil\TranslationMemory\Segment;

/**
 * The segments of a document after an XLIFF file was merged into them: every segment, in its order, the keys of those
 * the file changed, the units it skipped, and those in conflict with a target changed since the export, for a person to
 * choose; the segment of a conflict is left as it was.
 */
final readonly class MergeResult
{
    /**
     * @param list<Segment>  $segments
     * @param list<string>   $applied
     * @param list<Skipped>  $skipped
     * @param list<Conflict> $conflicts
     */
    public function __construct(
        public array $segments,
        public array $applied = [],
        public array $skipped = [],
        public array $conflicts = [],
    ) {
    }
}
