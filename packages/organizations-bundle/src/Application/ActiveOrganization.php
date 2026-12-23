<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application;

use Phil\OrganizationsBundle\Application\Contract\ActiveChoiceStore;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Exception\NotAMember;
use Phil\OrganizationsBundle\Application\Exception\PermissionDenied;
use Phil\OrganizationsBundle\Application\Exception\UnknownOrganization;
use Phil\OrganizationsBundle\Domain\Model\Membership;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;

/**
 * The organization a member acts in from one page to the next, and the role they chose for it.
 *
 * Only the choice is kept; the membership is read again each time, so that a role changed by someone else applies at the
 * member's next request. Once they left the organization, or lost the role they chose, the choice is forgotten and
 * `current()` gives null: the application asks them to choose again.
 */
final readonly class ActiveOrganization
{
    public function __construct(
        private OrganizationStore $store,
        private OrganizationAccess $access,
        private ActiveChoiceStore $choices,
    ) {
    }

    /**
     * @param string|null $role one of the member's roles, to act with its permissions only; all of them when null
     *
     * @throws UnknownOrganization when there is none
     * @throws NotAMember          when the member is not one of the organization
     * @throws PermissionDenied    when the member does not hold the role
     */
    public function choose(OrganizationId $organizationId, MemberId $member, ?string $role = null): ActiveContext
    {
        $organization = $this->access->organization($organizationId);
        $membership = $this->store->membership($organizationId, $member) ?? throw NotAMember::ofOrganization($organizationId->value);

        if (null !== $role && !$membership->roles->has($role)) {
            throw PermissionDenied::roleNotHeld();
        }

        $this->choices->write(new ActiveChoice($member, $organizationId, $role));

        return $this->context($organization, $membership, $role);
    }

    /**
     * @param MemberId $member the signed-in member; a choice another member made in the same session is forgotten
     */
    public function current(MemberId $member): ?ActiveContext
    {
        $choice = $this->choices->read();

        if (!$choice instanceof ActiveChoice) {
            return null;
        }

        $organization = $this->store->organization($choice->organizationId);
        $membership = $choice->memberId->equals($member) ? $this->store->membership($choice->organizationId, $member) : null;

        if (!$organization instanceof Organization || !$membership instanceof Membership || (null !== $choice->role && !$membership->roles->has($choice->role))) {
            $this->choices->forget();

            return null;
        }

        return $this->context($organization, $membership, $choice->role);
    }

    public function clear(): void
    {
        $this->choices->forget();
    }

    private function context(Organization $organization, Membership $membership, ?string $role): ActiveContext
    {
        return new ActiveContext(
            $organization,
            $role,
            null === $role ? $membership->roles->names : [$role],
            $this->access->permissions($organization->id, $membership->memberId, $role),
        );
    }
}
