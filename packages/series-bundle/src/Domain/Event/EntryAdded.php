<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Event;

/**
 * An entry was added to a series: what the application tells the followers of the series. Identifiers only.
 */
final readonly class EntryAdded
{
    public function __construct(
        public string $seriesId,
        public string $entryId,
        public string $targetType,
        public string $targetId,
    ) {
    }
}
