<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use DateTimeImmutable;
use Phil\Reputation\EntryType;

/**
 * A line of a history as its reader may see it.
 */
final readonly class HistoryEntry
{
    /**
     * @param int              $points  The points asked
     * @param int              $counted The points counted, under the daily cap and the annulment of serial votes
     * @param SubjectView|null $subject What was recognized, when the reader may see it
     * @param bool             $hidden  Whether the line has a subject the reader may not see
     */
    public function __construct(
        public EntryType $type,
        public int $points,
        public int $counted,
        public DateTimeImmutable $at,
        public bool $annulled,
        public ?string $kind,
        public ?SubjectView $subject,
        public bool $hidden,
        public ?string $reason,
    ) {
    }
}
