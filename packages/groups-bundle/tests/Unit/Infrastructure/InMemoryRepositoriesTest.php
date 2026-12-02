<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryGroupRepository::class)]
#[CoversClass(InMemoryMeetingRepository::class)]
final class InMemoryRepositoriesTest extends RepositoryContract
{
    private InMemoryGroupRepository $groupRepository;

    private InMemoryMeetingRepository $meetingRepository;

    #[Override]
    protected function setUp(): void
    {
        $this->groupRepository = new InMemoryGroupRepository();
        $this->meetingRepository = new InMemoryMeetingRepository();
    }

    #[Override]
    protected function groupStore(): GroupRepositoryInterface
    {
        return $this->groupRepository;
    }

    #[Override]
    protected function meetingStore(): MeetingRepositoryInterface
    {
        return $this->meetingRepository;
    }

    #[Override]
    protected function refresh(): void
    {
    }

    public function testNumericMembersAreKeptAsTheyAre(): void
    {
        $this->testMembershipsAreKeptCountedAndOrdered();
        $this->groupRepository->saveMembership(new Membership(self::CHESS, '42', GroupRole::Member, MembershipStatus::Active, new DateTimeImmutable('2026-12-03')));

        self::assertSame('42', $this->groupRepository->membership(self::CHESS, '42')?->member());
    }

    public function testGroupsOfTheSameNameAreListedByIdentifier(): void
    {
        $at = new DateTimeImmutable('2026-12-01');
        $ids = ['01JKGRP0000000000000000005', '01JKGRP0000000000000000004', '01JKGRP0000000000000000003', '01JKGRP0000000000000000002', '01JKGRP0000000000000000001'];

        foreach ($ids as $id) {
            $this->groupRepository->save(new Group($id, 'club-'.strtolower($id), 'Club', '', Visibility::Public, JoinPolicy::Open, 'ana', $at));
        }

        self::assertSame(array_reverse($ids), array_map(static fn (Group $group): string => $group->id(), $this->groupRepository->listed(10, 0)));
    }

    public function testRequestsOfTheSameMomentAreListedByMember(): void
    {
        $at = new DateTimeImmutable('2026-12-03');

        foreach (['eve', 'dan', 'cat', 'bob', 'amy'] as $member) {
            $this->groupRepository->saveMembership(new Membership(self::CHESS, $member, GroupRole::Member, MembershipStatus::Requested, $at));
        }

        self::assertSame(['amy', 'bob', 'cat', 'dan', 'eve'], array_map(static fn (Membership $membership): string => $membership->member(), $this->groupRepository->requests(self::CHESS, 10, 0)));
    }

    public function testTheRolesOrderTheMembersBeforeTheirDates(): void
    {
        $this->groupRepository->saveMembership(new Membership(self::CHESS, 'mia', GroupRole::Member, MembershipStatus::Active, new DateTimeImmutable('2026-12-02')));
        $this->groupRepository->saveMembership(new Membership(self::CHESS, 'cleo', GroupRole::CoOrganizer, MembershipStatus::Active, new DateTimeImmutable('2026-12-01')));
        $this->groupRepository->saveMembership(new Membership(self::CHESS, 'olga', GroupRole::Organizer, MembershipStatus::Active, new DateTimeImmutable('2026-12-05')));

        self::assertSame(['olga', 'cleo', 'mia'], array_map(static fn (Membership $membership): string => $membership->member(), $this->groupRepository->members(self::CHESS, 10, 0)));
    }
}
