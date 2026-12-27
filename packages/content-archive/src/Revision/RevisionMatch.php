<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\FieldChange;

/**
 * An older revision whose text is the current one again: the fields compared, and the other fields that differ all the
 * same, such as an image or a date.
 */
final readonly class RevisionMatch
{
    /**
     * @param list<string>      $covered
     * @param list<FieldChange> $elsewhere from the revision to the current one
     */
    public function __construct(
        public Revision $revision,
        public array $covered,
        public array $elsewhere,
    ) {
    }
}
