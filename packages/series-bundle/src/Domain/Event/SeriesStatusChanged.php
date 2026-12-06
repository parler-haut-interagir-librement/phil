<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Event;

/**
 * A series went from one status to another: ongoing, paused or finished. Identifiers only.
 */
final readonly class SeriesStatusChanged
{
    public function __construct(
        public string $seriesId,
        public string $from,
        public string $to,
    ) {
    }
}
