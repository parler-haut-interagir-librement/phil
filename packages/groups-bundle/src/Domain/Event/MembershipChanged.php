<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Event;

use Phil\GroupsBundle\Domain\Enum\MembershipChange;

/**
 * A membership changed: who, in which group, what happened, and who did it when it was not the person. Identifiers
 * only.
 */
final readonly class MembershipChanged
{
    public function __construct(
        public string $groupId,
        public string $member,
        public MembershipChange $change,
        public ?string $by = null,
    ) {
    }
}
