<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A membership ends soon, at `$endsAt`: the moment to remind its holder to renew.
 */
final readonly class MembershipExpiring extends MembershipEvent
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
