<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Thread;

/**
 * An entry as a timeline shows it: the source it came from, the entry, and its thread when the timeline declares it.
 */
final readonly class Item
{
    public function __construct(
        public string $timeline,
        public string $source,
        public Entry $entry,
        public ?Thread $thread = null,
    ) {
    }

    /**
     * The identifier of the entry in a page, unique on the timeline: `<timeline>-<source>-<entry>`.
     */
    public function anchor(): string
    {
        return $this->timeline.'-'.$this->source.'-'.$this->entry->id;
    }
}
