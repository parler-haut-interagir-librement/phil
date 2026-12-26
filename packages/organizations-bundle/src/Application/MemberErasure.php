<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application;

use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Contract\UnitStore;
use Phil\OrganizationsBundle\Domain\Event\InvitationRevoked;
use Phil\OrganizationsBundle\Domain\Event\MemberLeft;
use Phil\OrganizationsBundle\Domain\Event\OrganizationLeftWithoutOwner;
use Phil\OrganizationsBundle\Domain\Event\TeamMemberRemoved;
use Phil\OrganizationsBundle\Domain\Event\UnitMemberRemoved;
use Phil\OrganizationsBundle\Domain\Model\Invitation;
use Phil\OrganizationsBundle\Domain\Model\Membership;
use Phil\OrganizationsBundle\Domain\Model\Team;
use Phil\OrganizationsBundle\Domain\Status\InvitationState;
use Phil\OrganizationsBundle\Domain\Status\LeaveReason;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Psr\Clock\ClockInterface;

/**
 * Erases a member from every organization, for a right to erasure, and says what it kept.
 *
 * A right of the person is never refused for the organization's sake: the last owner is removed too, and the
 * organization is announced by `OrganizationLeftWithoutOwner`, for an operator to name a new owner. The member's team
 * and unit memberships go with their memberships; the invitations they created and that could still be used are revoked, and
 * every invitation they created forgets them. The traces of their removals go too. Erasing a member twice changes nothing more.
 */
final readonly class MemberErasure
{
    public function __construct(
        private OrganizationStore $store,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private ?UnitStore $units = null,
    ) {
    }

    /**
     * One transaction for each organization, then one for the invitations: an erasure cut short is run again.
     */
    public function erase(MemberId $member): void
    {
        foreach ($this->organizationsOf($member) as $organizationId) {
            $this->leave($organizationId, $member);
        }

        $this->work->run(function (EventRecorder $events) use ($member): void {
            $now = $this->clock->now();

            foreach ($this->store->invitationsCreatedBy($member) as $invitation) {
                if (InvitationState::Usable === $invitation->stateAt($now) && $this->store->revokeInvitation($invitation->id, $now)) {
                    $events->record(new InvitationRevoked($invitation->organizationId->value, $invitation->id->value));
                }
            }

            $this->store->forgetInvitationCreator($member);

            foreach ($this->store->removalsOf($member) as $removal) {
                $this->store->deleteRemoval($removal->organizationId, $member);
            }

            // Left of a team that is gone: no organization could be found for them.
            foreach ($this->store->teamMembershipsOf($member) as $membership) {
                $this->store->deleteTeamMembership($membership->teamId, $member);
            }
        }, $member);
    }

    /**
     * @return list<Invitation> the invitations the member created, the newest first
     */
    public function invitationsCreatedBy(MemberId $member): array
    {
        return $this->store->invitationsCreatedBy($member);
    }

    private function leave(OrganizationId $organizationId, MemberId $member): void
    {
        $this->work->run(function (EventRecorder $events) use ($organizationId, $member): void {
            $this->store->organization($organizationId, true);
            $membership = $this->store->membership($organizationId, $member);

            foreach ($this->store->teamMembershipsOf($member, $organizationId) as $teamMembership) {
                $events->record(new TeamMemberRemoved($organizationId->value, $teamMembership->teamId->value, $member->value, $teamMembership->roles->names));
            }

            foreach ($this->units?->unitMembershipsOf($member, $organizationId) ?? [] as $unitMembership) {
                $events->record(new UnitMemberRemoved($organizationId->value, $unitMembership->unitId->value, $member->value, $unitMembership->roles->names));
            }

            $this->store->deleteMembership($organizationId, $member);

            if (!$membership instanceof Membership) {
                return;
            }

            $events->record(new MemberLeft($organizationId->value, $member->value, $membership->roles->names, LeaveReason::Erased));

            if ($membership->roles->has(RoleCatalog::OWNER) && 0 === $this->store->countWithRole($organizationId, RoleCatalog::OWNER)) {
                $events->record(new OrganizationLeftWithoutOwner($organizationId->value));
            }
        }, $member);
    }

    /**
     * The organizations the member belongs to, and those where only a team or unit membership is left of them.
     *
     * @return array<string, OrganizationId>
     */
    private function organizationsOf(MemberId $member): array
    {
        $found = [];

        foreach ([...$this->store->membershipsOf($member), ...$this->units?->unitMembershipsOf($member) ?? []] as $membership) {
            $found[$membership->organizationId->value] = $membership->organizationId;
        }

        foreach ($this->store->teamMembershipsOf($member) as $membership) {
            $team = $this->store->team($membership->teamId);

            if ($team instanceof Team) {
                $found[$team->organizationId->value] = $team->organizationId;
            }
        }

        return $found;
    }
}
