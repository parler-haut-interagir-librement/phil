<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceSubscriptionBundle\Application\Contract\OrganizationMembership;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Psr\Clock\ClockInterface;

/**
 * The organizations of phil/commerce-subscription-bundle read from the memberships: a member attached to a membership
 * in good standing belongs to its holder, so the features of the holder's subscriptions open to them too.
 */
final readonly class AttachedOrganizations implements OrganizationMembership
{
    private const int READ = 100;

    public function __construct(
        private MembershipRepository $memberships,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function organizationsOf(string $member): array
    {
        $now = $this->clock->now();
        $holders = [];

        foreach ($this->memberships->attaching($member) as $membership) {
            if ($membership->inGoodStandingAt($now)) {
                $holders[] = $membership->member;
            }
        }

        return \array_slice(array_unique($holders), 0, self::READ);
    }
}
