<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

/**
 * How many of something a member may take — guest tickets, bookings — and where the number comes from, so that the
 * member is told: "2 guest tickets, granted by your family membership".
 */
final readonly class Quota
{
    /**
     * @param string|null $level        the level that grants it; `null` when it is the application's default
     * @param string|null $membershipId the membership of that level the member holds or is attached to
     */
    public function __construct(
        public string $key,
        public int $limit,
        public ?string $level = null,
        public ?string $membershipId = null,
    ) {
    }

    public function fromMembership(): bool
    {
        return null !== $this->level;
    }
}
