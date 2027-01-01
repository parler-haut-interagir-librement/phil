<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Privacy\GroupsPrivacy;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupsPrivacy::class)]
#[CoversClass(Groups::class)]
final class GroupsPrivacyTest extends TestCase
{
    public function testAMemberIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World();
        $chess = $world->groups->create('ana', 'chess', 'Chess club');
        $world->groups->invite($chess->id(), 'ana', 'bo');
        $world->groups->join($chess->id(), 'bo');
        $world->groups->join($chess->id(), 'cy');

        $meeting = $world->meetings->schedule($chess->id(), 'ana', 'Game', new DateTimeImmutable('2026-12-01 19:00', new DateTimeZone('America/Toronto')));
        $world->meetings->record($meeting->id(), 'ana', $meeting->start(), 'bo', true);
        $world->meetings->record($meeting->id(), 'ana', $meeting->start(), 'cy', false);

        $privacy = new GroupsPrivacy($world->groups);
        $bo = DataSubject::fromString('bo');

        self::assertSame('groups', $privacy->module()->value);
        self::assertSame([
            'memberships' => [['group' => 'Chess club', 'role' => 'member', 'status' => 'active', 'changed_at' => '2026-12-02T10:00:00-05:00', 'joined_at' => '2026-12-02T10:00:00-05:00']],
            'attendance' => [['meeting' => 'Game', 'occurrence' => '2026-12-02T00:00:00Z', 'present' => true, 'recorded_at' => '2026-12-02T10:00:00-05:00']],
        ], $privacy->export($bo));

        $report = $privacy->erase($bo);

        self::assertEquals([
            'phil_groups_membership' => ErasureEffect::Deleted,
            'phil_groups_attendance' => ErasureEffect::Deleted,
            'phil_groups_membership.invited_by' => ErasureEffect::Pseudonymised,
            'phil_groups_attendance.recorded_by' => ErasureEffect::Pseudonymised,
            'phil_groups_group.created_by' => ErasureEffect::Pseudonymised,
            'phil_groups_meeting.created_by' => ErasureEffect::Pseudonymised,
        ], $report->effects);
        self::assertSame([], $privacy->export($bo));
        self::assertCount(2, $privacy->export(DataSubject::fromString('cy')));
        self::assertEquals($report, $privacy->erase($bo));
    }

    public function testAnInvitationIsExportedWithoutADateOfArrival(): void
    {
        $world = new World();
        $chess = $world->groups->create('ana', 'chess', 'Chess club');
        $world->groups->invite($chess->id(), 'ana', 'bo');

        self::assertSame([['group' => 'Chess club', 'role' => 'member', 'status' => 'invited', 'changed_at' => '2026-12-02T10:00:00-05:00', 'joined_at' => null]], $world->groups->export('bo')['memberships']);
    }

    public function testEveryMembershipAndEveryAttendanceIsExported(): void
    {
        $world = new World();
        $at = new DateTimeImmutable('2026-12-01 10:00 UTC');

        for ($i = 0; $i <= Groups::MAX_MEMBERSHIPS; ++$i) {
            $world->groupRepository->saveMembership(new Membership(\sprintf('01JKGRP%019d', $i), 'bo', GroupRole::Member, MembershipStatus::Active, $at));
        }

        for ($i = 0; $i <= Groups::MAX_ATTENDANCE; ++$i) {
            $world->meetingRepository->saveAttendance(new Attendance(\sprintf('01JKMEET%018d', $i), '2026-12-02T00:00:00Z', 'bo', true, 'ana', $at));
        }

        $export = $world->groups->export('bo');

        self::assertCount(Groups::MAX_MEMBERSHIPS + 1, $export['memberships']);
        self::assertCount(Groups::MAX_ATTENDANCE + 1, $export['attendance']);
        self::assertNull($export['memberships'][0]['group']);
        self::assertNull($export['attendance'][0]['meeting']);
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new GroupsPrivacy(new World()->groups);
        $address = DataSubject::fromString('bo@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('groups', $privacy->erase($address)->module->value);
    }
}
