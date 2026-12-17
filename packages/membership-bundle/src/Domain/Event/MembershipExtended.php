<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A membership was renewed or extended, its end moved to `$endsAt`, `null` for one that no longer ends.
 */
final readonly class MembershipExtended extends MembershipEvent
{
    public function __construct(
        string $membershipId,
        string $member,
        string $level,
        public ?DateTimeImmutable $endsAt,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($membershipId, $member, $level, $occurredAt);
    }
}
