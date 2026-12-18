<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A fact of a membership, with identifiers only: a mailing, an activity feed or a badge reads what else it needs from
 * its own store. `Memberships` and `RenewalReminders` dispatch each one by its class, when given an event dispatcher,
 * before the application flushes.
 */
abstract readonly class MembershipEvent implements DomainEvent
{
    public function __construct(
        public string $membershipId,
        public string $member,
        public string $level,
        private DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
