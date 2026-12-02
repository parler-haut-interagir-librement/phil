<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use DateTimeImmutable;

/**
 * A measure a member holds against a target, since a moment, until another or for good.
 */
final readonly class Restriction
{
    /**
     * @param string                 $owner the member who holds the measure
     * @param DateTimeImmutable|null $until the moment the measure ends; null for good
     */
    public function __construct(
        public string $owner,
        public Target $target,
        public RestrictionLevel $level,
        public DateTimeImmutable $since,
        public ?DateTimeImmutable $until = null,
    ) {
    }

    /**
     * Whether the measure holds at that moment: it holds until the moment it ends, excluded.
     */
    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        return !$this->until instanceof DateTimeImmutable || $moment < $this->until;
    }
}
