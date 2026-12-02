<?php

declare(strict_types=1);

namespace Phil\Reputation;

use DateTimeImmutable;

/**
 * A line of a member's readable history: what earned or cost points, and how many it counted. It never names the peer
 * who recognized: the history explains the number, it does not expose the voters.
 */
final readonly class HistoryLine
{
    /**
     * @param int         $points   The points asked
     * @param int         $counted  The points counted: fewer than asked once the daily cap is reached, none when annulled
     * @param bool        $annulled Whether serial voting annulled the recognition
     * @param string|null $reason   The reason of a correction, shown to the member
     */
    public function __construct(
        public EntryType $type,
        public int $points,
        public int $counted,
        public DateTimeImmutable $at,
        public bool $annulled = false,
        public ?string $kind = null,
        public ?string $subject = null,
        public ?string $reason = null,
    ) {
    }
}
