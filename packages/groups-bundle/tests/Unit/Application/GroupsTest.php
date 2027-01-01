<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\CreationRefusal;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipChange;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Event\GroupCreated;
use Phil\GroupsBundle\Domain\Event\GroupDeleted;
use Phil\GroupsBundle\Domain\Event\GroupOrphaned;
use Phil\GroupsBundle\Domain\Event\MembershipChanged;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Exception\SlugTaken;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

#[CoversClass(Groups::class)]
#[CoversClass(CreationRefusal::class)]
#[CoversClass(GroupNotFound::class)]
#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(MembershipRefused::class)]
#[CoversClass(LastOrganizer::class)]
#[CoversClass(SlugTaken::class)]
#[CoversClass(MembershipChanged::class)]
#[CoversClass(GroupCreated::class)]
#[CoversClass(GroupDeleted::class)]
#[CoversClass(GroupOrphaned::class)]
final class GroupsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    private function group(Visibility $visibility = Visibility::Public, JoinPolicy $joinPolicy = JoinPolicy::Open, string $slug = 'chess'): Group
    {
        return $this->world->groups->create('ana', $slug, 'Chess club', 'Tuesdays.', $visibility, $joinPolicy);
    }

    public function testCreatingAGroup(): void
    {
        $group = $this->group(Visibility::Private, JoinPolicy::Request);

        self::assertSame(['chess', 'Chess club', 'Tuesdays.', Visibility::Private, JoinPolicy::Request, 'ana'], [$group->slug(), $group->name(), $group->description(), $group->visibility(), $group->joinPolicy(), $group->createdBy()]);
        self::assertSame('2026-12-02 10:00:00', $group->createdAt()->format('Y-m-d H:i:s'));
        self::assertSame($group, $this->world->groupRepository->find($group->id()));
        self::assertSame(GroupRole::Organizer, $this->world->groups->roleOf($group->id(), 'ana'));
        self::assertSame(1, $this->world->groupRepository->countOrganizers($group->id()));
        self::assertTrue($this->world->spaces->view(Groups::space($group->id()))->isActive(GroupModules::MEETINGS));
        self::assertFalse($this->world->spaces->view(Groups::space($group->id()))->isActive('forum'));
        self::assertEquals([new GroupCreated($group->id(), 'ana')], $this->world->events->all());
    }

    public function testTheDefaultsOfAGroup(): void
    {
        $group = $this->world->groups->create('ana', 'go', 'Go');

        self::assertSame(['', Visibility::Public, JoinPolicy::Open], [$group->description(), $group->visibility(), $group->joinPolicy()]);
    }

    public function testTheDefaultModulesAreEnabledInOrder(): void
    {
        $world = new World(defaultModules: ['forum', GroupModules::MEETINGS]);
        $group = $world->groups->create('ana', 'go', 'Go');

        $active = array_keys($world->spaces->view(Groups::space($group->id()))->activeModules());
        sort($active);
        self::assertSame(['forum', 'meetings'], $active);
    }

    public function testNoModuleIsEnabledWithoutDefaults(): void
    {
        $world = new World(defaultModules: []);
        $group = $world->groups->create('ana', 'go', 'Go');

        self::assertSame([], $world->spaces->view(Groups::space($group->id()))->activeModules());
    }

    public function testTheCreationPolicyDecides(): void
    {
        $world = new World(new class implements GroupCreationPolicyInterface {
            public function refusal(string $member): ?string
            {
                return 'ana' === $member ? null : 'Not yet.';
            }
        });

        self::assertSame('ana', $world->groups->create('ana', 'go', 'Go')->createdBy());

        try {
            $world->groups->create('bo', 'chess', 'Chess');
            self::fail('The policy refuses bo.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('Not yet.', $actionNotAllowed->getMessage());
            self::assertNull($actionNotAllowed->shown);
        }

        self::assertNull($world->groupRepository->findBySlug('chess'));
    }

    public function testARefusalToTranslateIsKeptForThePage(): void
    {
        $sentence = new CreationRefusal('Come back tomorrow.', 'site.tomorrow', domain: 'site');
        $message = new TranslatableMessage('site.tomorrow');

        foreach ([[$sentence, 'Come back tomorrow.'], [$message, 'The creation policy refuses the member.']] as [$refusal, $logged]) {
            $world = new World(new readonly class($refusal) implements GroupCreationPolicyInterface {
                public function __construct(private TranslatableInterface $refusal)
                {
                }

                public function refusal(string $member): TranslatableInterface
                {
                    return $this->refusal;
                }
            });

            try {
                $world->groups->create('bo', 'chess', 'Chess');
                self::fail('The policy refuses bo.');
            } catch (ActionNotAllowed $actionNotAllowed) {
                self::assertSame($logged, $actionNotAllowed->getMessage());
                self::assertSame($refusal, $actionNotAllowed->shown);
            }
        }
    }

    public function testTheCreatorIsChecked(): void
    {
        $this->expectException(InvalidGroup::class);

        $this->world->groups->create('', 'go', 'Go');
    }

    public function testASlugIsTakenOnce(): void
    {
        $this->group();

        self::assertThrown(SlugTaken::class, 'Another group already goes by the slug "chess".', fn (): Group => $this->world->groups->create('bo', 'chess', 'Other'));
    }

    public function testAGroupThatIsGoneIsNotChanged(): void
    {
        $id = '01JKGRP0000000000000000009';

        foreach ([
            fn () => $this->world->groups->leave($id, 'ana'),
            fn () => $this->world->groups->remove($id, 'ana', 'bo'),
            fn (): Membership => $this->world->groups->changeRole($id, 'ana', 'bo', GroupRole::Member),
            fn () => $this->world->groups->delete($id, 'ana'),
        ] as $change) {
            self::assertThrown(GroupNotFound::class, $id, $change);
        }
    }

    public function testRevisingAGroup(): void
    {
        $group = $this->group();
        $this->group(slug: 'go');

        $revised = $this->world->groups->revise($group->id(), 'ana', 'chess', 'Chess and go', '', Visibility::Secret, JoinPolicy::Invitation);
        self::assertSame(['chess', 'Chess and go', Visibility::Secret, JoinPolicy::Invitation], [$revised->slug(), $revised->name(), $revised->visibility(), $revised->joinPolicy()]);

        $this->world->groups->revise($group->id(), 'ana', 'chess-club', 'Chess', '', Visibility::Public, JoinPolicy::Open);
        self::assertSame($group, $this->world->groupRepository->findBySlug('chess-club'));

        $this->expectException(SlugTaken::class);
        $this->world->groups->revise($group->id(), 'ana', 'go', 'Chess', '', Visibility::Public, JoinPolicy::Open);
    }

    public function testOnlyAnOrganizerRevises(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);

        self::assertThrown(ActionNotAllowed::class, 'Only an organizer of the group does that.', fn (): Group => $this->world->groups->revise($group->id(), 'bo', 'chess', 'Mine', '', Visibility::Public, JoinPolicy::Open));
    }

    public function testDeletingAGroup(): void
    {
        $group = $this->group();
        $other = $this->group(slug: 'go');
        $this->world->groups->join($group->id(), 'bo');
        $meeting = $this->world->meetings->schedule($group->id(), 'ana', 'Game', new DateTimeImmutable('2026-12-01 19:00', new DateTimeZone('America/Toronto')));
        $kept = $this->world->meetings->schedule($other->id(), 'ana', 'Game', new DateTimeImmutable('2026-12-01 19:00', new DateTimeZone('America/Toronto')));
        $this->world->events->clear();

        $this->world->groups->delete($group->id(), 'ana');

        self::assertNull($this->world->groupRepository->find($group->id()));
        self::assertNull($this->world->groupRepository->membership($group->id(), 'bo'));
        self::assertNull($this->world->meetingRepository->find($meeting->id()));
        self::assertSame($kept, $this->world->meetingRepository->find($kept->id()));
        self::assertSame([], $this->world->spaces->view(Groups::space($group->id()))->activeModules());
        self::assertEquals([new GroupDeleted($group->id(), 'ana')], $this->world->events->all());
    }

    public function testOnlyAnOrganizerDeletes(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');

        $this->expectException(ActionNotAllowed::class);

        $this->world->groups->delete($group->id(), 'bo');
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        self::assertThrown(GroupNotFound::class, 'No group "01JKGRP0000000000000000000" was found.', fn (): Membership => $this->world->groups->join('01JKGRP0000000000000000000', 'bo'));
    }

    public function testJoiningAnOpenGroup(): void
    {
        $group = $this->group();
        $this->world->events->clear();

        $membership = $this->world->groups->join($group->id(), 'bo');

        self::assertSame([MembershipStatus::Active, GroupRole::Member], [$membership->status(), $membership->role()]);
        self::assertSame($membership, $this->world->groupRepository->membership($group->id(), 'bo'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::Joined)], $this->world->events->all());

        self::assertThrown(MembershipRefused::class, 'The person is already a member of the group.', fn (): Membership => $this->world->groups->join($group->id(), 'bo'));
    }

    public function testAskingToJoin(): void
    {
        $group = $this->group(Visibility::Private, JoinPolicy::Request);
        $this->world->events->clear();

        $request = $this->world->groups->join($group->id(), 'bo');
        self::assertSame(MembershipStatus::Requested, $request->status());
        self::assertSame($request, $this->world->groups->join($group->id(), 'bo'));
        self::assertNull($this->world->groups->roleOf($group->id(), 'bo'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::Requested)], $this->world->events->all());

        $this->world->clock->modify('+1 hour');
        $approved = $this->world->groups->approve($group->id(), 'ana', 'bo');
        self::assertSame(MembershipStatus::Active, $approved->status());
        self::assertSame('2026-12-02 11:00', $approved->changedAt()->format('Y-m-d H:i'));
        self::assertSame(GroupRole::Member, $this->world->groups->roleOf($group->id(), 'bo'));
        self::assertEquals(new MembershipChanged($group->id(), 'bo', MembershipChange::Approved, 'ana'), $this->world->events->all()[1]);
    }

    public function testApprovingNeedsARequest(): void
    {
        $group = $this->group(Visibility::Private, JoinPolicy::Request);

        self::assertThrown(MembershipRefused::class, 'The person has no request waiting in the group.', fn (): Membership => $this->world->groups->approve($group->id(), 'ana', 'bo'));
    }

    public function testApprovingAnActiveMemberIsRefused(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');

        $this->expectException(MembershipRefused::class);

        $this->world->groups->approve($group->id(), 'ana', 'bo');
    }

    public function testAMemberDoesNotApprove(): void
    {
        $group = $this->group(Visibility::Public, JoinPolicy::Request);
        $this->world->groups->invite($group->id(), 'ana', 'bo');
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->join($group->id(), 'cy');

        self::assertThrown(ActionNotAllowed::class, 'Only an organizer or a co-organizer manages the members of the group.', fn (): Membership => $this->world->groups->approve($group->id(), 'bo', 'cy'));
    }

    public function testAGroupOnInvitationOnly(): void
    {
        $group = $this->group(Visibility::Public, JoinPolicy::Invitation);

        try {
            $this->world->groups->join($group->id(), 'bo');
            self::fail('The group is joined on invitation only.');
        } catch (MembershipRefused $membershipRefused) {
            self::assertSame('The group is joined on invitation only.', $membershipRefused->getMessage());
        }

        $this->world->events->clear();
        $invitation = $this->world->groups->invite($group->id(), 'ana', 'bo');
        self::assertSame([MembershipStatus::Invited, 'ana'], [$invitation->status(), $invitation->invitedBy()]);
        self::assertSame($invitation, $this->world->groups->invite($group->id(), 'ana', 'bo'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::Invited, 'ana')], $this->world->events->all());

        $joined = $this->world->groups->join($group->id(), 'bo');
        self::assertSame(MembershipStatus::Active, $joined->status());
        self::assertEquals(new MembershipChanged($group->id(), 'bo', MembershipChange::Joined), $this->world->events->all()[1]);

        $this->expectException(MembershipRefused::class);
        $this->world->groups->invite($group->id(), 'ana', 'bo');
    }

    public function testInvitingAPersonWhoAskedApproves(): void
    {
        $group = $this->group(Visibility::Public, JoinPolicy::Request);
        $this->world->groups->join($group->id(), 'bo');

        $membership = $this->world->groups->invite($group->id(), 'ana', 'bo');

        self::assertSame(MembershipStatus::Active, $membership->status());
        self::assertEquals(new MembershipChanged($group->id(), 'bo', MembershipChange::Approved, 'ana'), $this->world->events->all()[2]);
    }

    public function testASecretGroupIsNotFoundWithoutAnInvitation(): void
    {
        $group = $this->group(Visibility::Secret, JoinPolicy::Open);

        try {
            $this->world->groups->join($group->id(), 'bo');
            self::fail('The group is secret.');
        } catch (GroupNotFound) {
            self::assertNull($this->world->groupRepository->membership($group->id(), 'bo'));
        }

        $this->world->groups->invite($group->id(), 'ana', 'bo');
        self::assertTrue($this->world->groups->join($group->id(), 'bo')->isActive());
    }

    public function testLeaving(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->events->clear();

        $this->world->groups->leave($group->id(), 'bo');

        self::assertNull($this->world->groupRepository->membership($group->id(), 'bo'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::Left)], $this->world->events->all());

        self::assertThrown(MembershipRefused::class, 'The person has no membership in the group.', fn () => $this->world->groups->leave($group->id(), 'bo'));
    }

    public function testTheLastOrganizerStays(): void
    {
        $group = $this->group();

        self::assertThrown(LastOrganizer::class, \sprintf('The group "%s" keeps at least one organizer', $group->id()), fn () => $this->world->groups->leave($group->id(), 'ana'));
    }

    public function testAnOrganizerLeavesOnceAnotherIsNamed(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::Organizer);

        $this->world->groups->leave($group->id(), 'ana');

        self::assertNull($this->world->groups->roleOf($group->id(), 'ana'));
        self::assertSame(GroupRole::Organizer, $this->world->groups->roleOf($group->id(), 'bo'));
    }

    public function testRemoving(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->join($group->id(), 'cy');
        $this->world->groups->changeRole($group->id(), 'ana', 'cy', GroupRole::CoOrganizer);
        $this->world->events->clear();

        $this->world->groups->remove($group->id(), 'cy', 'bo');

        self::assertNull($this->world->groupRepository->membership($group->id(), 'bo'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::Removed, 'cy')], $this->world->events->all());
    }

    public function testRemovingNobodyIsRefused(): void
    {
        $group = $this->group();

        $this->expectException(MembershipRefused::class);

        $this->world->groups->remove($group->id(), 'ana', 'bo');
    }

    public function testACoOrganizerDoesNotRemoveAnotherManager(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->join($group->id(), 'cy');
        $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);
        $this->world->groups->changeRole($group->id(), 'ana', 'cy', GroupRole::CoOrganizer);

        try {
            $this->world->groups->remove($group->id(), 'cy', 'ana');
            self::fail('A co-organizer removes no organizer.');
        } catch (ActionNotAllowed $actionNotAllowed) {
            self::assertSame('Only an organizer removes an organizer or a co-organizer.', $actionNotAllowed->getMessage());
        }

        $this->expectException(ActionNotAllowed::class);
        $this->world->groups->remove($group->id(), 'cy', 'bo');
    }

    public function testAnOrganizerRemovesACoOrganizerButNotTheLastOrganizer(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);

        $this->world->groups->remove($group->id(), 'ana', 'bo');
        self::assertNull($this->world->groupRepository->membership($group->id(), 'bo'));

        $this->expectException(LastOrganizer::class);
        $this->world->groups->remove($group->id(), 'ana', 'ana');
    }

    public function testChangingARole(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->events->clear();
        $this->world->clock->modify('+1 day');

        $membership = $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);

        self::assertSame(GroupRole::CoOrganizer, $membership->role());
        self::assertSame('2026-12-03', $membership->changedAt()->format('Y-m-d'));
        self::assertEquals([new MembershipChanged($group->id(), 'bo', MembershipChange::RoleChanged, 'ana')], $this->world->events->all());

        self::assertSame($membership, $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer));
        self::assertCount(1, $this->world->events->all());
    }

    public function testTheSameRoleKeepsTheLastOrganizer(): void
    {
        $group = $this->group();

        self::assertSame(GroupRole::Organizer, $this->world->groups->changeRole($group->id(), 'ana', 'ana', GroupRole::Organizer)->role());
    }

    public function testTheLastOrganizerDoesNotStepDown(): void
    {
        $group = $this->group();

        $this->expectException(LastOrganizer::class);

        $this->world->groups->changeRole($group->id(), 'ana', 'ana', GroupRole::Member);
    }

    public function testOnlyAnActiveMemberIsGivenARole(): void
    {
        $group = $this->group(Visibility::Public, JoinPolicy::Request);
        $this->world->groups->join($group->id(), 'bo');

        self::assertThrown(MembershipRefused::class, 'Only an active member is given a role.', fn (): Membership => $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::Organizer));
    }

    public function testACoOrganizerDoesNotChangeRoles(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->join($group->id(), 'cy');
        $this->world->groups->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);

        $this->expectException(ActionNotAllowed::class);

        $this->world->groups->changeRole($group->id(), 'bo', 'cy', GroupRole::CoOrganizer);
    }

    public function testForgettingAPerson(): void
    {
        $chess = $this->group();
        $go = $this->group(slug: 'go');
        $shared = $this->group(slug: 'shared');
        $this->world->groups->join($shared->id(), 'bo');
        $this->world->groups->changeRole($shared->id(), 'ana', 'bo', GroupRole::Organizer);
        $this->world->groups->join($chess->id(), 'bo');

        $meeting = $this->world->meetings->schedule($chess->id(), 'ana', 'Game', new DateTimeImmutable('2026-12-01 19:00', new DateTimeZone('America/Toronto')));
        $this->world->meetings->record($meeting->id(), 'ana', $meeting->start(), 'ana', true);
        $this->world->meetings->record($meeting->id(), 'ana', $meeting->start(), 'bo', true);
        $this->world->events->clear();

        self::assertSame([$chess->id(), $go->id()], $this->world->groups->forgetMember('ana'));

        self::assertSame([], $this->world->groupRepository->membershipsOf('ana', 10));
        self::assertNull($this->world->meetingRepository->attendanceOf($meeting->id(), '2026-12-02T00:00:00Z', 'ana'));
        self::assertNotNull($this->world->meetingRepository->attendanceOf($meeting->id(), '2026-12-02T00:00:00Z', 'bo'));
        self::assertEquals([
            new MembershipChanged($chess->id(), 'ana', MembershipChange::Forgotten),
            new GroupOrphaned($chess->id()),
            new MembershipChanged($go->id(), 'ana', MembershipChange::Forgotten),
            new GroupOrphaned($go->id()),
            new MembershipChanged($shared->id(), 'ana', MembershipChange::Forgotten),
        ], $this->world->events->all());
    }

    public function testForgettingAPersonNamesThemNowhereElse(): void
    {
        $chess = $this->group();
        $this->world->groups->invite($chess->id(), 'ana', 'bo');
        $this->world->groups->join($chess->id(), 'bo');

        $meeting = $this->world->meetings->schedule($chess->id(), 'ana', 'Game', new DateTimeImmutable('2026-12-01 19:00', new DateTimeZone('America/Toronto')));
        $this->world->meetings->record($meeting->id(), 'ana', $meeting->start(), 'bo', true);

        $this->world->groups->forgetMember('ana');

        self::assertSame('deleted-member', $this->world->groupRepository->find($chess->id())?->createdBy());
        self::assertSame('deleted-member', $this->world->groupRepository->membership($chess->id(), 'bo')?->invitedBy());
        self::assertSame('deleted-member', $this->world->meetingRepository->find($meeting->id())?->createdBy());
        self::assertSame('deleted-member', $this->world->meetingRepository->attendanceOf($meeting->id(), '2026-12-02T00:00:00Z', 'bo')?->recordedBy());
    }

    public function testForgettingAPersonOfMoreGroupsThanOneReadGives(): void
    {
        for ($i = 0; $i <= Groups::MAX_MEMBERSHIPS; ++$i) {
            $this->world->groupRepository->saveMembership(new Membership(\sprintf('01JKGRP%019d', $i), 'bo', GroupRole::Member, MembershipStatus::Active, new DateTimeImmutable('2026-12-01 10:00 UTC')));
        }

        $this->world->groups->forgetMember('bo');

        self::assertSame([], $this->world->groupRepository->membershipsOf('bo', 1));
    }

    public function testForgettingAMemberOrphansNothing(): void
    {
        $group = $this->group();
        $this->world->groups->join($group->id(), 'bo');

        self::assertSame([], $this->world->groups->forgetMember('bo'));
        self::assertSame(1, $this->world->groupRepository->countMembers($group->id()));
    }

    public function testWhoHoldsAPermission(): void
    {
        $group = $this->group(Visibility::Public, JoinPolicy::Request);
        $this->world->groups->join($group->id(), 'bo');
        $this->world->groups->invite($group->id(), 'ana', 'cy');
        $this->world->groups->join($group->id(), 'cy');

        self::assertTrue($this->world->groups->allows($group->id(), 'ana', GroupModules::ATTENDANCE));
        self::assertTrue($this->world->groups->allows($group->id(), 'ana', GroupModules::MANAGE_MEETINGS));
        self::assertFalse($this->world->groups->allows($group->id(), 'cy', GroupModules::MANAGE_MEETINGS));
        self::assertFalse($this->world->groups->allows($group->id(), 'bo', GroupModules::MANAGE_MEETINGS));
        self::assertFalse($this->world->groups->allows($group->id(), 'dee', GroupModules::MANAGE_MEETINGS));
        self::assertNull($this->world->groups->roleOf($group->id(), 'bo'));
        self::assertSame(GroupRole::Member, $this->world->groups->roleOf($group->id(), 'cy'));
    }

    public function testTheSpaceOfAGroup(): void
    {
        $space = Groups::space('01JKGRP0000000000000000000');

        self::assertSame(['group', '01JKGRP0000000000000000000'], [$space->kind, $space->id]);
    }
}
