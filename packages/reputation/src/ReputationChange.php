<?php

declare(strict_types=1);

namespace Phil\Reputation;

use DateTimeImmutable;

/**
 * A change of a member's points, and what caused it.
 */
final readonly class ReputationChange
{
    public function __construct(
        public string $member,
        public int $from,
        public int $to,
        public EntryType $cause,
        public DateTimeImmutable $at,
    ) {
    }

    public function delta(): int
    {
        return $this->to - $this->from;
    }
}
