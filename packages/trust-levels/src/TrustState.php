<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;

/**
 * Where a member stands: the level, since when, since when it is no longer met when it is not, and the pin set by
 * hand, if any.
 */
final readonly class TrustState
{
    public string $member;

    public string $level;

    public function __construct(
        string $member,
        string $level,
        public DateTimeImmutable $since,
        public ?DateTimeImmutable $failingSince = null,
        public ?Pin $pin = null,
    ) {
        $this->member = Identifier::member($member);
        $this->level = Identifier::name($level);
    }
}
