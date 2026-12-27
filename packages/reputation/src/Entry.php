<?php

declare(strict_types=1);

namespace Phil\Reputation;

use DateTimeImmutable;

/**
 * A line of the ledger: a recognition, a correction or a "not helpful", as recorded. The points it adds to the
 * reputation are decided when the ledger is read, under the daily cap and the floor.
 */
final readonly class Entry
{
    /**
     * @param string      $id       At most 64 characters; stable for a recognition, a "not helpful" or a correction with a key, so that each is given once
     * @param int         $points   The points asked: those of the kind, those of the correction, zero for a "not helpful"
     * @param bool        $capped   Whether the points count toward the daily cap
     * @param string      $by       The peer who recognized, or the moderator who corrected
     * @param string      $day      The day of the rules' time zone, as `Y-m-d`
     * @param bool        $annulled Whether serial voting annulled it: it stays recorded and adds nothing
     * @param string|null $kind     The kind of recognition
     * @param string|null $subject  What was recognized
     * @param string|null $reason   The reason of a correction
     */
    public function __construct(
        public string $id,
        public EntryType $type,
        public string $member,
        public int $points,
        public bool $capped,
        public string $by,
        public DateTimeImmutable $at,
        public string $day,
        public bool $annulled = false,
        public ?string $kind = null,
        public ?string $subject = null,
        public ?string $reason = null,
    ) {
    }

    public function annul(): self
    {
        return new self($this->id, $this->type, $this->member, $this->points, $this->capped, $this->by, $this->at, $this->day, true, $this->kind, $this->subject, $this->reason);
    }
}
