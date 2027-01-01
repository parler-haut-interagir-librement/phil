<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\Model\Membership;
use PHPUnit\Framework\TestCase;

/**
 * What every pair of repositories does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string CHESS = '01JKGRP0000000000000000001';

    protected const string GO = '01JKGRP0000000000000000002';

    protected const string MEETING = '01JKMEET000000000000000001';

    abstract protected function groupStore(): GroupRepositoryInterface;

    abstract protected function meetingStore(): MeetingRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    private function groupNamed(string $id, string $slug, string $name, Visibility $visibility): Group
    {
        $group = new Group($id, $slug, $name, 'About '.$name, $visibility, JoinPolicy::Request, 'ana', $this->at('2026-12-01 10:00:00'));
        $this->groupStore()->save($group);

        return $group;
    }

    private function member(string $groupId, string $member, GroupRole $role, MembershipStatus $status, string $at): void
    {
        $this->groupStore()->saveMembership(new Membership($groupId, $member, $role, $status, $this->at($at)));
    }

    public function testGroupsAreKeptAndFound(): void
    {
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Private);
        $this->refresh();

        $found = $this->groupStore()->find(self::CHESS);
        self::assertNotNull($found);
        self::assertSame(['chess', 'Chess', 'About Chess', Visibility::Private, JoinPolicy::Request, 'ana', '2026-12-01 10:00:00'], [$found->slug(), $found->name(), $found->description(), $found->visibility(), $found->joinPolicy(), $found->createdBy(), $found->createdAt()->format('Y-m-d H:i:s')]);
        self::assertSame(self::CHESS, $this->groupStore()->findBySlug('chess')?->id());
        self::assertNull($this->groupStore()->find(self::GO));
        self::assertNull($this->groupStore()->findBySlug('go'));

        $found->revise('chess-club', 'Chess club', '', Visibility::Public, JoinPolicy::Open);
        $this->groupStore()->save($found);
        $this->refresh();
        self::assertSame('Chess club', $this->groupStore()->findBySlug('chess-club')?->name());
    }

    public function testTheDirectoryListsPublicAndPrivateGroupsByName(): void
    {
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Private);
        $this->groupNamed(self::GO, 'go', 'Archery', Visibility::Public);
        $this->groupNamed('01JKGRP0000000000000000003', 'u', 'Bridge', Visibility::Unlisted);
        $this->groupNamed('01JKGRP0000000000000000004', 's', 'Bowling', Visibility::Secret);
        $this->refresh();

        $slugs = static fn (array $groups): array => array_map(static fn (Group $group): string => $group->slug(), $groups);
        self::assertSame(['go', 'chess'], $slugs($this->groupStore()->listed(10, 0)));
        self::assertSame(['chess'], $slugs($this->groupStore()->listed(1, 1)));
        self::assertSame(['go'], $slugs($this->groupStore()->listed(1, 0)));
    }

    public function testMembershipsAreKeptCountedAndOrdered(): void
    {
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Public);
        $this->groupNamed(self::GO, 'go', 'Go', Visibility::Public);
        $this->member(self::CHESS, 'zed', GroupRole::Member, MembershipStatus::Active, '2026-12-01 09:00');
        $this->member(self::CHESS, 'bo', GroupRole::Member, MembershipStatus::Active, '2026-12-01 11:00');
        $this->member(self::CHESS, 'ana', GroupRole::Organizer, MembershipStatus::Active, '2026-12-01 12:00');
        $this->member(self::CHESS, 'cy', GroupRole::CoOrganizer, MembershipStatus::Active, '2026-12-01 13:00');
        $this->member(self::CHESS, 'dee', GroupRole::Organizer, MembershipStatus::Invited, '2026-12-01 08:00');
        $this->member(self::CHESS, 'eve', GroupRole::Member, MembershipStatus::Requested, '2026-12-02 08:00');
        $this->member(self::CHESS, 'fay', GroupRole::Member, MembershipStatus::Requested, '2026-12-01 08:00');
        $this->member(self::GO, 'bo', GroupRole::Organizer, MembershipStatus::Active, '2026-12-01 08:00');
        $this->refresh();

        $members = static fn (array $rows): array => array_map(static fn (Membership $row): string => $row->member(), $rows);
        self::assertSame(['ana', 'cy', 'zed', 'bo'], $members($this->groupStore()->members(self::CHESS, 10, 0)));
        self::assertSame(['cy', 'zed'], $members($this->groupStore()->members(self::CHESS, 2, 1)));
        self::assertSame(['fay', 'eve'], $members($this->groupStore()->requests(self::CHESS, 10, 0)));
        self::assertSame(['eve'], $members($this->groupStore()->requests(self::CHESS, 1, 1)));
        self::assertSame(4, $this->groupStore()->countMembers(self::CHESS));
        self::assertSame(1, $this->groupStore()->countOrganizers(self::CHESS));
        self::assertSame(1, $this->groupStore()->countOrganizers(self::GO));
        self::assertSame(0, $this->groupStore()->countMembers('01JKGRP0000000000000000009'));
        self::assertSame([self::CHESS, self::GO], array_map(static fn (Membership $row): string => $row->groupId(), $this->groupStore()->membershipsOf('bo', 10)));
        self::assertCount(1, $this->groupStore()->membershipsOf('bo', 1));
        self::assertSame([self::GO], array_map(static fn (Membership $row): string => $row->groupId(), $this->groupStore()->membershipsOf('bo', 10, self::CHESS)));

        $found = $this->groupStore()->membership(self::CHESS, 'dee');
        self::assertNotNull($found);
        self::assertSame([GroupRole::Organizer, MembershipStatus::Invited], [$found->role(), $found->status()]);
        self::assertNull($this->groupStore()->membership(self::GO, 'dee'));

        $found->activate($this->at('2026-12-02 10:00'));
        $this->groupStore()->saveMembership($found);
        $this->refresh();
        self::assertSame(2, $this->groupStore()->countOrganizers(self::CHESS));

        $bo = $this->groupStore()->membership(self::CHESS, 'bo');
        self::assertNotNull($bo);
        $this->groupStore()->removeMembership($bo);
        $this->refresh();
        self::assertNull($this->groupStore()->membership(self::CHESS, 'bo'));
        self::assertNotNull($this->groupStore()->membership(self::GO, 'bo'));
    }

    public function testAMemberWhoTakesARoleThenGivesItBackKeepsTheirPlace(): void
    {
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Public);
        $this->member(self::CHESS, 'zed', GroupRole::Member, MembershipStatus::Active, '2026-12-01 09:00');
        $this->member(self::CHESS, 'bo', GroupRole::Member, MembershipStatus::Active, '2026-12-01 10:00');
        $this->member(self::CHESS, 'cy', GroupRole::Member, MembershipStatus::Active, '2026-12-01 11:00');
        $this->member(self::CHESS, 'ana', GroupRole::Member, MembershipStatus::Active, '2026-12-01 11:00');

        foreach ([GroupRole::CoOrganizer, GroupRole::Member] as $role) {
            $zed = $this->groupStore()->membership(self::CHESS, 'zed');
            self::assertNotNull($zed);
            $zed->changeRole($role, $this->at('2026-12-02 09:00'));
            $this->groupStore()->saveMembership($zed);
            $this->refresh();
        }

        self::assertSame(['zed', 'bo', 'ana', 'cy'], array_map(static fn (Membership $row): string => $row->member(), $this->groupStore()->members(self::CHESS, 10, 0)));
        self::assertEquals($this->at('2026-12-01 09:00'), $this->groupStore()->membership(self::CHESS, 'zed')?->joinedAt());
    }

    public function testAChangeIsGivenTheRowsOfTheStoreAndGivesItsResult(): void
    {
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Public);
        $this->groupNamed(self::GO, 'go', 'Go', Visibility::Public);
        $this->member(self::CHESS, 'bo', GroupRole::CoOrganizer, MembershipStatus::Active, '2026-12-01 09:00');
        $this->refresh();
        $store = $this->groupStore();

        self::assertSame(
            ['chess', null, GroupRole::CoOrganizer, null, null],
            $store->transactional(static fn (): array => [
                $store->lock(self::CHESS)?->slug(),
                $store->lock('01JKGRP0000000000000000009'),
                $store->currentMembership(self::CHESS, 'bo')?->role(),
                $store->currentMembership(self::GO, 'bo'),
                $store->currentMembership(self::CHESS, 'cy'),
            ]),
        );
    }

    public function testRemovingAGroupRemovesItsMemberships(): void
    {
        $chess = $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Public);
        $this->groupNamed(self::GO, 'go', 'Go', Visibility::Public);
        $this->member(self::CHESS, 'bo', GroupRole::Member, MembershipStatus::Active, '2026-12-01 09:00');
        $this->member(self::GO, 'bo', GroupRole::Member, MembershipStatus::Active, '2026-12-01 09:00');

        $this->groupStore()->remove($chess);
        $this->refresh();

        self::assertNull($this->groupStore()->find(self::CHESS));
        self::assertSame([self::GO], array_map(static fn (Membership $row): string => $row->groupId(), $this->groupStore()->membershipsOf('bo', 10)));
    }

    public function testMeetingsAndAttendance(): void
    {
        $start = new DateTimeImmutable('2026-11-03 19:00', new DateTimeZone('America/Toronto'));
        $this->meetingStore()->save(new Meeting(self::MEETING, self::CHESS, 'Weekly', $start, 'FREQ=WEEKLY', 90, 'Library', 'ana'));
        $this->meetingStore()->save(new Meeting('01JKMEET000000000000000002', self::CHESS, 'Once', $start, null, 60, null, 'ana'));
        $this->meetingStore()->save(new Meeting('01JKMEET000000000000000003', self::GO, 'Other', $start, null, 60, null, 'ana'));
        $this->meetingStore()->saveAttendance(new Attendance(self::MEETING, '2026-11-04T00:00:00Z', 'cy', false, 'ana', $this->at('2026-11-04 01:00')));
        $this->meetingStore()->saveAttendance(new Attendance(self::MEETING, '2026-11-04T00:00:00Z', 'bo', true, 'ana', $this->at('2026-11-04 01:00')));
        $this->meetingStore()->saveAttendance(new Attendance(self::MEETING, '2026-11-11T00:00:00Z', 'bo', true, 'ana', $this->at('2026-11-11 01:00')));
        $this->refresh();

        $meeting = $this->meetingStore()->find(self::MEETING);
        self::assertNotNull($meeting);
        self::assertSame(['Weekly', '2026-11-03 19:00 America/Toronto', 'FREQ=WEEKLY', 90, 'Library'], [$meeting->title(), $meeting->start()->format('Y-m-d H:i e'), $meeting->rule(), $meeting->duration(), $meeting->location()]);
        self::assertNull($this->meetingStore()->find('01JKMEET000000000000000009'));
        self::assertSame([self::MEETING, '01JKMEET000000000000000002'], array_map(static fn (Meeting $row): string => $row->id(), $this->meetingStore()->ofGroup(self::CHESS, 10)));
        self::assertCount(1, $this->meetingStore()->ofGroup(self::CHESS, 1));

        $members = static fn (array $rows): array => array_map(static fn (Attendance $row): string => $row->member(), $rows);
        self::assertSame(['bo', 'cy'], $members($this->meetingStore()->attendance(self::MEETING, '2026-11-04T00:00:00Z', 10, 0)));
        self::assertSame(['cy'], $members($this->meetingStore()->attendance(self::MEETING, '2026-11-04T00:00:00Z', 1, 1)));
        $kept = static fn (array $rows): array => array_map(static fn (Attendance $row): string => $row->meetingId().' '.$row->occurrence(), $rows);
        $this->meetingStore()->saveAttendance(new Attendance('01JKMEET000000000000000000', '2026-11-20T00:00:00Z', 'bo', true, 'ana', $this->at('2026-11-20 01:00')));
        self::assertSame(['01JKMEET000000000000000000 2026-11-20T00:00:00Z', self::MEETING.' 2026-11-04T00:00:00Z', self::MEETING.' 2026-11-11T00:00:00Z'], $kept($this->meetingStore()->attendanceOfMember('bo', 10, 0)));
        self::assertSame([self::MEETING.' 2026-11-04T00:00:00Z'], $kept($this->meetingStore()->attendanceOfMember('bo', 1, 1)));
        $row = $this->meetingStore()->attendanceOf(self::MEETING, '2026-11-04T00:00:00Z', 'cy');
        self::assertNotNull($row);
        self::assertFalse($row->isPresent());
        self::assertNull($this->meetingStore()->attendanceOf(self::MEETING, '2026-11-04T00:00:00Z', 'dee'));

        $row->record(true, 'ana', $this->at('2026-11-05 01:00'));
        $this->meetingStore()->saveAttendance($row);
        $this->meetingStore()->forgetMember('bo');
        $this->refresh();
        self::assertSame(['cy'], $members($this->meetingStore()->attendance(self::MEETING, '2026-11-04T00:00:00Z', 10, 0)));
        self::assertSame([], $this->meetingStore()->attendance(self::MEETING, '2026-11-11T00:00:00Z', 10, 0));
        self::assertTrue($this->meetingStore()->attendanceOf(self::MEETING, '2026-11-04T00:00:00Z', 'cy')?->isPresent());

        $meeting = $this->meetingStore()->find(self::MEETING);
        self::assertNotNull($meeting);
        $this->meetingStore()->remove($meeting);
        $this->refresh();
        self::assertNull($this->meetingStore()->find(self::MEETING));
        self::assertSame([], $this->meetingStore()->attendance(self::MEETING, '2026-11-04T00:00:00Z', 10, 0));
        self::assertNotNull($this->meetingStore()->find('01JKMEET000000000000000002'));
    }

    public function testAPersonIsReplacedWhereTheyActedOnly(): void
    {
        $start = new DateTimeImmutable('2026-11-03 19:00', new DateTimeZone('America/Toronto'));
        $this->groupNamed(self::CHESS, 'chess', 'Chess', Visibility::Public);
        $this->groupStore()->save(new Group(self::GO, 'go', 'Go', '', Visibility::Public, JoinPolicy::Open, 'bo', $this->at('2026-12-01 10:00:00')));
        $this->groupStore()->saveMembership(new Membership(self::GO, 'cy', GroupRole::Member, MembershipStatus::Invited, $this->at('2026-12-01 10:00'), 'bo'));
        $this->groupStore()->saveMembership(new Membership(self::CHESS, 'ana', GroupRole::Organizer, MembershipStatus::Active, $this->at('2026-12-01 10:00')));
        $this->groupStore()->saveMembership(new Membership(self::CHESS, 'cy', GroupRole::Member, MembershipStatus::Invited, $this->at('2026-12-01 10:00'), 'ana'));
        self::assertSame([self::CHESS, self::GO], array_map(static fn (Membership $row): string => $row->groupId(), $this->groupStore()->membershipsOf('cy', 10)));
        $this->meetingStore()->save(new Meeting(self::MEETING, self::CHESS, 'Weekly', $start, null, 90, null, 'ana'));
        $this->meetingStore()->save(new Meeting('01JKMEET000000000000000002', self::GO, 'Other', $start, null, 60, null, 'bo'));
        $this->meetingStore()->saveAttendance(new Attendance(self::MEETING, '2026-11-04T00:00:00Z', 'ana', true, 'bo', $this->at('2026-11-04 01:00')));
        $this->meetingStore()->saveAttendance(new Attendance(self::MEETING, '2026-11-04T00:00:00Z', 'cy', true, 'ana', $this->at('2026-11-04 01:00')));

        $this->meetingStore()->saveAttendance(new Attendance('01JKMEET000000000000000002', '2026-11-04T00:00:00Z', 'cy', true, 'ana', $this->at('2026-11-04 01:00')));

        self::assertSame(2, $this->groupStore()->replaceMember('ana', 'ghost'));
        self::assertSame(0, $this->groupStore()->replaceMember('ana', 'ghost'));
        self::assertSame('ghost', $this->groupStore()->find(self::CHESS)?->createdBy());
        self::assertSame('bo', $this->groupStore()->find(self::GO)?->createdBy());
        self::assertNull($this->groupStore()->membership(self::CHESS, 'ana')?->invitedBy());
        self::assertSame('ghost', $this->groupStore()->membership(self::CHESS, 'cy')?->invitedBy());
        self::assertSame('bo', $this->groupStore()->membership(self::GO, 'cy')?->invitedBy());

        // What was read before the change is read again after it.
        self::assertSame('ana', $this->meetingStore()->find(self::MEETING)?->createdBy());
        self::assertSame(3, $this->meetingStore()->replaceMember('ana', 'ghost'));
        self::assertSame(0, $this->meetingStore()->replaceMember('ana', 'ghost'));
        self::assertSame('ghost', $this->meetingStore()->find(self::MEETING)?->createdBy());
        self::assertSame('bo', $this->meetingStore()->find('01JKMEET000000000000000002')?->createdBy());
        self::assertSame('bo', $this->meetingStore()->attendanceOf(self::MEETING, '2026-11-04T00:00:00Z', 'ana')?->recordedBy());
        self::assertSame('ghost', $this->meetingStore()->attendanceOf(self::MEETING, '2026-11-04T00:00:00Z', 'cy')?->recordedBy());
        self::assertSame('ghost', $this->meetingStore()->attendanceOf('01JKMEET000000000000000002', '2026-11-04T00:00:00Z', 'cy')?->recordedBy());
    }
}
