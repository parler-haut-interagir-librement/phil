<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

/**
 * Saves that follow each other without an editorial change, shown as one line; and, when a person brought an older text
 * back, the last revision that held it.
 */
final readonly class RevisionGroup
{
    /**
     * @param non-empty-list<Revision> $revisions the oldest first
     */
    public function __construct(
        public array $revisions,
        public ?Revision $returnsTo = null,
    ) {
    }

    public function first(): Revision
    {
        return $this->revisions[0];
    }

    public function last(): Revision
    {
        return $this->revisions[\count($this->revisions) - 1];
    }
}
