<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Application;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Membership\CardCheck;
use Phil\MembershipBundle\Domain\Membership\CardCode;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Quota;
use Phil\MembershipBundle\Domain\Model\Membership;

/**
 * Where members stand: a member's best status, the roster at a date, the quotas and products their levels open, what
 * a member card says. A member stands through their own memberships and those they are attached to.
 */
final readonly class Standing
{
    /**
     * @param array<string, int> $defaultQuotas the quantity of each quota for someone no level grants it to
     */
    public function __construct(
        private MembershipRepository $memberships,
        private LevelCatalog $levels,
        private array $defaultQuotas = [],
    ) {
    }

    /**
     * The best status among the member's memberships at `$at`; `null` for someone who never held one.
     */
    public function statusOf(string $member, DateTimeImmutable $at): ?MembershipStatus
    {
        $statuses = array_map(static fn (Membership $membership): MembershipStatus => $membership->statusAt($at), $this->standingMemberships($member));
        usort($statuses, static fn (MembershipStatus $a, MembershipStatus $b): int => $b->rank() <=> $a->rank());

        return $statuses[0] ?? null;
    }

    public function isMember(string $member, DateTimeImmutable $at): bool
    {
        return $this->statusOf($member, $at)?->inGoodStanding() ?? false;
    }

    /**
     * The members in good standing at `$at`, a page at a time: the electorate of an assembly, its quorum's base.
     *
     * @return list<string>
     */
    public function roster(DateTimeImmutable $at, int $limit = 500, int $offset = 0): array
    {
        return $this->memberships->inGoodStandingAt($at, $limit, $offset);
    }

    public function countMembers(DateTimeImmutable $at): int
    {
        return $this->memberships->countInGoodStandingAt($at);
    }

    /**
     * The member's quota of `$key` at `$at`: the largest a level in good standing grants, with that level and
     * membership as its provenance, else the application's default — zero without one.
     */
    public function quota(string $member, string $key, DateTimeImmutable $at): Quota
    {
        $quota = new Quota($key, $this->defaultQuotas[$key] ?? 0);

        foreach ($this->standingMemberships($member) as $membership) {
            $granted = $this->levels->find($membership->level())?->quota($key);

            if (null !== $granted && $membership->inGoodStandingAt($at) && (!$quota->fromMembership() || $granted > $quota->limit)) {
                $quota = new Quota($key, $granted, $membership->level(), $membership->id);
            }
        }

        return $quota;
    }

    /**
     * Whether the member may buy a product at `$at`: anyone, when no level opens it; else a member in good standing at
     * one of the levels that open it.
     */
    public function mayBuy(string $member, string $product, DateTimeImmutable $at): bool
    {
        $levels = $this->levels->opening($product);

        if ([] === $levels) {
            return true;
        }

        return array_any($this->standingMemberships($member), static fn (Membership $membership): bool => \in_array($membership->level(), $levels, true) && $membership->inGoodStandingAt($at));
    }

    /**
     * What the member card with this code says at `$at`; `null` for a code no card carries.
     */
    public function checkCard(string $code, DateTimeImmutable $at): ?CardCheck
    {
        $cardCode = CardCode::read($code);
        $membership = $cardCode instanceof CardCode ? $this->memberships->findByCard($cardCode->value) : null;

        return $membership instanceof Membership ? new CardCheck($membership->statusAt($at), $membership->level(), $membership->endsAt()) : null;
    }

    /**
     * @return list<Membership>
     */
    private function standingMemberships(string $member): array
    {
        return [...$this->memberships->heldBy($member), ...$this->memberships->attaching($member)];
    }
}
