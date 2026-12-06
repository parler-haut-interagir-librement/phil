<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Enum\EntryState;
use Phil\SeriesBundle\Domain\Model\Entry;

/**
 * Where one entry stands for a member: read, open or locked; the date it opens, when it is known — a locked entry
 * whose date is not known yet waits for the one before it to be read, or for the member to start —; and the date the
 * member read it.
 */
final readonly class EntryProgress
{
    public function __construct(
        public Entry $entry,
        public EntryState $state,
        public ?DateTimeImmutable $opensAt,
        public ?DateTimeImmutable $readAt,
    ) {
    }
}
