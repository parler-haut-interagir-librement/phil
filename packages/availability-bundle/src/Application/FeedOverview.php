<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use DateTimeImmutable;
use Phil\Availability\Holidays\Holiday;

/**
 * A calendar of holidays as the managers see it. The address of a feed is never here.
 */
final readonly class FeedOverview
{
    /**
     * @param ?string       $problem   why the last read failed, in one word: a `FeedProblem`
     * @param bool          $damaged   whether what was kept cannot be read: no holiday closes until the next read
     * @param list<Holiday> $next      the next holidays, from today
     * @param bool          $refreshes whether it is a feed, which can be read again
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?DateTimeImmutable $checkedAt = null,
        public ?DateTimeImmutable $succeededAt = null,
        public ?string $problem = null,
        public bool $damaged = false,
        public array $next = [],
        public bool $refreshes = true,
    ) {
    }

    /**
     * Whether nothing was ever read of it, so that it closes no day.
     */
    public function isEmpty(): bool
    {
        return $this->refreshes && !$this->succeededAt instanceof DateTimeImmutable;
    }
}
