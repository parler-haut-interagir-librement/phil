<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\GroupAccess;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Group::class)]
#[CoversClass(Membership::class)]
#[CoversClass(Attendance::class)]
#[CoversClass(Occurrence::class)]
#[CoversClass(GroupAccess::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string GROUP = '01JKGRP0000000000000000000';

    private const string MEETING = '01JKMEET000000000000000000';

    public function testAGroupKeepsWhatItIsGiven(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $group = new Group(self::GROUP, 'chess', ' Chess club ', 'Every Tuesday.', Visibility::Private, JoinPolicy::Request, 'ana', $at);

        self::assertSame(self::GROUP, $group->id());
        self::assertSame('chess', $group->slug());
        self::assertSame('Chess club', $group->name());
        self::assertSame('Every Tuesday.', $group->description());
        self::assertSame(Visibility::Private, $group->visibility());
        self::assertSame(JoinPolicy::Request, $group->joinPolicy());
        self::assertSame('ana', $group->createdBy());
        self::assertSame($at, $group->createdAt());

        $group->revise('go', 'Go club', '', Visibility::Secret, JoinPolicy::Invitation);
        self::assertSame(['go', 'Go club', '', Visibility::Secret, JoinPolicy::Invitation], [$group->slug(), $group->name(), $group->description(), $group->visibility(), $group->joinPolicy()]);
    }

    public function testAGroupChecksItsValues(): void
    {
        self::assertThrown(InvalidGroup::class, 'A group name is 1 to 120 characters', static fn (): Group => new Group(self::GROUP, 'chess', str_repeat('a', 121), '', Visibility::Public, JoinPolicy::Open, 'ana', new DateTimeImmutable()));
    }

    public function testAGroupChecksItsCreator(): void
    {
        $this->expectException(InvalidGroup::class);

        new Group(self::GROUP, 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open, 'ana@example.org', new DateTimeImmutable());
    }

    public function testAMembership(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $later = new DateTimeImmutable('2026-12-03 10:00:00');
        $membership = new Membership(self::GROUP, 'bo', GroupRole::Member, MembershipStatus::Invited, $at, 'ana');

        self::assertSame([self::GROUP, 'bo', GroupRole::Member, MembershipStatus::Invited, 'ana', $at], [$membership->groupId(), $membership->member(), $membership->role(), $membership->status(), $membership->invitedBy(), $membership->changedAt()]);
        self::assertFalse($membership->isActive());
        self::assertNull($membership->joinedAt());
        self::assertFalse($membership->managesMembers());

        $membership->activate($later);
        self::assertTrue($membership->isActive());
        self::assertSame([$later, $later], [$membership->changedAt(), $membership->joinedAt()]);
        self::assertFalse($membership->isOrganizer());
        self::assertFalse($membership->managesMembers());

        $membership->changeRole(GroupRole::CoOrganizer, $at);
        self::assertSame(GroupRole::CoOrganizer, $membership->role());
        self::assertSame([$at, $later], [$membership->changedAt(), $membership->joinedAt()]);
        self::assertFalse($membership->isOrganizer());
        self::assertTrue($membership->managesMembers());

        $membership->changeRole(GroupRole::Organizer, $at);
        self::assertTrue($membership->isOrganizer());

        $active = new Membership(self::GROUP, 'bo', GroupRole::Member, MembershipStatus::Active, $at);
        self::assertNull($active->invitedBy());
        self::assertSame($at, $active->joinedAt());
    }

    public function testAnInactiveOrganizerIsNoOrganizer(): void
    {
        $membership = new Membership(self::GROUP, 'bo', GroupRole::Organizer, MembershipStatus::Invited, new DateTimeImmutable());

        self::assertFalse($membership->isOrganizer());
        self::assertFalse($membership->managesMembers());
    }

    public function testAMembershipChecksWhoInvited(): void
    {
        $this->expectException(InvalidGroup::class);

        new Membership(self::GROUP, 'bo', GroupRole::Member, MembershipStatus::Invited, new DateTimeImmutable(), '');
    }

    public function testAnAttendance(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $attendance = new Attendance(self::MEETING, '2026-12-09T00:00:00Z', 'bo', true, 'ana', $at);

        self::assertSame([self::MEETING, '2026-12-09T00:00:00Z', 'bo', true, 'ana', $at], [$attendance->meetingId(), $attendance->occurrence(), $attendance->member(), $attendance->isPresent(), $attendance->recordedBy(), $attendance->recordedAt()]);

        $later = new DateTimeImmutable('2026-12-03 10:00:00');
        $attendance->record(false, 'cy', $later);
        self::assertSame([false, 'cy', $later], [$attendance->isPresent(), $attendance->recordedBy(), $attendance->recordedAt()]);
    }

    public function testAnAttendanceChecksItsOccurrence(): void
    {
        self::assertThrown(InvalidGroup::class, 'An occurrence is its start in UTC, as "2026-12-09T00:00:00Z"; "2026-02-30T00:00:00Z" is not.', static fn (): Attendance => new Attendance(self::MEETING, '2026-02-30T00:00:00Z', 'bo', true, 'ana', new DateTimeImmutable()));
    }

    public function testAnOccurrenceKeyIsItsStartInUtc(): void
    {
        $start = new DateTimeImmutable('2026-12-08 19:00:00', new DateTimeZone('America/Toronto'));
        $occurrence = new Occurrence(self::MEETING, $start, $start->modify('+2 hours'));

        self::assertSame('2026-12-09T00:00:00Z', $occurrence->key);
        self::assertSame(self::MEETING, $occurrence->meetingId);
        self::assertSame('America/Toronto', $occurrence->start->getTimezone()->getName());
        self::assertSame('2026-12-09T00:00:00Z', Occurrence::checkKey('2026-12-09T00:00:00Z'));
    }

    public function testAKeyNotWrittenExactlyIsRefused(): void
    {
        $this->expectException(InvalidGroup::class);

        Occurrence::checkKey('2026-12-09T00:00:00+00:00');
    }

    public function testWhatAPersonSeesOfAGroup(): void
    {
        $at = new DateTimeImmutable();
        $active = new Membership(self::GROUP, 'bo', GroupRole::Member, MembershipStatus::Active, $at);
        $invited = new Membership(self::GROUP, 'cy', GroupRole::Member, MembershipStatus::Invited, $at);
        $seen = [];

        foreach (Visibility::cases() as $visibility) {
            $group = new Group(self::GROUP, 'chess', 'Chess', '', $visibility, JoinPolicy::Open, 'ana', $at);
            $seen[$visibility->value] = [
                GroupAccess::seesCard($group, null), GroupAccess::seesContent($group, null),
                GroupAccess::seesCard($group, $invited), GroupAccess::seesContent($group, $invited),
                GroupAccess::seesCard($group, $active), GroupAccess::seesContent($group, $active),
            ];
        }

        self::assertSame([
            'public' => [true, true, true, true, true, true],
            'unlisted' => [true, true, true, true, true, true],
            'private' => [true, false, true, false, true, true],
            'secret' => [false, false, true, false, true, true],
        ], $seen);
    }
}
