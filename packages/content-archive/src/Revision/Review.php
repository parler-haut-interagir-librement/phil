<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\FieldChange;

/**
 * What a reviewer sees of the revision a link points to: the revision itself, never a later one in its place, the
 * revisions saved since, and what they change.
 */
final readonly class Review
{
    /**
     * @param list<Revision>    $newer   the oldest first, without those the editor saved on its own
     * @param list<FieldChange> $changes from the revision to the last of the newer ones
     */
    public function __construct(
        public Revision $revision,
        public bool $isCurrent,
        public array $newer,
        public array $changes,
    ) {
    }

    /**
     * Whether to tell the reviewer that the text changed since.
     */
    public function isOutdated(): bool
    {
        return [] !== $this->changes;
    }
}
