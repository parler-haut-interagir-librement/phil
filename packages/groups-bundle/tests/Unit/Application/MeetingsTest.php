<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Event\AttendanceRecorded;
use Phil\GroupsBundle\Domain\Event\MeetingCancelled;
use Phil\GroupsBundle\Domain\Event\MeetingScheduled;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Exception\MeetingNotFound;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Meetings::class)]
#[CoversClass(MeetingNotFound::class)]
#[CoversClass(MeetingScheduled::class)]
#[CoversClass(MeetingCancelled::class)]
#[CoversClass(AttendanceRecorded::class)]
final class MeetingsTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private Group $group;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->group = $this->world->groups->create('ana', 'chess', 'Chess club', '', Visibility::Private, JoinPolicy::Open);
        $this->world->groups->join($this->group->id(), 'bo');
        $this->world->groups->join($this->group->id(), 'cy');
        $this->world->groups->changeRole($this->group->id(), 'ana', 'cy', GroupRole::CoOrganizer);
        $this->world->events->clear();
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }

    private function weekly(): Meeting
    {
        return $this->world->meetings->schedule($this->group->id(), 'cy', 'Weekly game', $this->at('2026-10-27 19:00'), 'FREQ=WEEKLY;BYDAY=TU', 150, 'Library');
    }

    /**
     * @param list<Occurrence> $occurrences
     *
     * @return list<string>
     */
    private function starts(array $occurrences): array
    {
        return array_map(static fn (Occurrence $occurrence): string => $occurrence->start->format('m-d H:i').'/'.$occurrence->end->format('H:i'), $occurrences);
    }

    public function testSchedulingAMeeting(): void
    {
        $meeting = $this->weekly();

        self::assertSame([$this->group->id(), 'Weekly game', 'FREQ=WEEKLY;BYDAY=TU', 150, 'Library', 'cy'], [$meeting->groupId(), $meeting->title(), $meeting->rule(), $meeting->duration(), $meeting->location(), $meeting->createdBy()]);
        self::assertSame($meeting, $this->world->meetingRepository->find($meeting->id()));
        self::assertEquals([new MeetingScheduled($meeting->id(), $this->group->id())], $this->world->events->all());
    }

    public function testTheDefaultsOfAMeeting(): void
    {
        $meeting = $this->world->meetings->schedule($this->group->id(), 'ana', 'Launch', $this->at('2026-12-10 19:00'));

        self::assertSame([null, 120, null], [$meeting->rule(), $meeting->duration(), $meeting->location()]);
    }

    public function testAMemberDoesNotSchedule(): void
    {
        self::assertThrown(ActionNotAllowed::class, 'The permission "meetings.manage" of the group is needed, with its module active.', fn (): Meeting => $this->world->meetings->schedule($this->group->id(), 'bo', 'Mine', $this->at('2026-12-10 19:00')));
    }

    public function testNoMeetingWithoutTheModule(): void
    {
        $this->world->spaces->disable(Groups::space($this->group->id()), GroupModules::MEETINGS);

        $this->expectException(ActionNotAllowed::class);

        $this->world->meetings->schedule($this->group->id(), 'ana', 'Game', $this->at('2026-12-10 19:00'));
    }

    public function testAGroupSchedulesAHundredMeetings(): void
    {
        for ($meeting = 0; $meeting < Meetings::MAX_PER_GROUP; ++$meeting) {
            $this->world->meetings->schedule($this->group->id(), 'ana', 'Game', $this->at('2026-12-10 19:00'));
        }

        self::assertThrown(InvalidGroup::class, 'A group schedules at most 100 meetings; cancel one first.', fn (): Meeting => $this->world->meetings->schedule($this->group->id(), 'ana', 'Game', $this->at('2026-12-10 19:00')));
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $this->expectException(GroupNotFound::class);

        $this->world->meetings->schedule('01JKGRP0000000000000000000', 'ana', 'Game', $this->at('2026-12-10 19:00'));
    }

    public function testReschedulingAMeeting(): void
    {
        $meeting = $this->weekly();
        $this->world->events->clear();

        $rescheduled = $this->world->meetings->reschedule($meeting->id(), 'ana', 'Monthly game', $this->at('2026-11-05 18:00'), 'FREQ=MONTHLY;BYDAY=1TH', 60, null);

        self::assertSame(['Monthly game', 'FREQ=MONTHLY;BYDAY=1TH', 60, null], [$rescheduled->title(), $rescheduled->rule(), $rescheduled->duration(), $rescheduled->location()]);
        self::assertEquals([new MeetingScheduled($meeting->id(), $this->group->id())], $this->world->events->all());
    }

    public function testAMemberDoesNotReschedule(): void
    {
        $meeting = $this->weekly();

        $this->expectException(ActionNotAllowed::class);

        $this->world->meetings->reschedule($meeting->id(), 'bo', 'Mine', $this->at('2026-11-05 18:00'), null, 60, null);
    }

    public function testCancellingAMeeting(): void
    {
        $meeting = $this->weekly();
        $this->world->meetings->record($meeting->id(), 'ana', $this->at('2026-11-24 19:00'), 'bo', true);
        $this->world->events->clear();

        $this->world->meetings->cancel($meeting->id(), 'cy');

        self::assertNull($this->world->meetingRepository->find($meeting->id()));
        self::assertNull($this->world->meetingRepository->attendanceOf($meeting->id(), '2026-11-25T00:00:00Z', 'bo'));
        self::assertEquals([new MeetingCancelled($meeting->id(), $this->group->id())], $this->world->events->all());
    }

    public function testAMemberDoesNotCancel(): void
    {
        $meeting = $this->weekly();

        $this->expectException(ActionNotAllowed::class);

        $this->world->meetings->cancel($meeting->id(), 'bo');
    }

    public function testAnUnknownMeetingIsNotFound(): void
    {
        self::assertThrown(MeetingNotFound::class, 'No meeting "01JKMEET000000000000000000" was found.', fn () => $this->world->meetings->cancel('01JKMEET000000000000000000', 'ana'));
    }

    public function testAMeetingWhoseGroupIsGoneIsNotFound(): void
    {
        $meeting = $this->weekly();
        $this->world->groupRepository->remove($this->group);

        $this->expectException(MeetingNotFound::class);

        $this->world->meetings->occurrences($meeting->id(), 'ana', $this->at('2026-11-01'), $this->at('2026-12-01'));
    }

    public function testTheOccurrencesKeepTheirHour(): void
    {
        $meeting = $this->weekly();

        self::assertSame(
            ['10-27 19:00/21:30', '11-03 19:00/21:30', '11-10 19:00/21:30'],
            $this->starts($this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-10-01'), $this->at('2026-11-10 19:00'))),
        );
        self::assertSame(['11-03 19:00/21:30'], $this->starts($this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-11-01'), $this->at('2026-12-31'), 1)));
        self::assertSame([], $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-11-04'), $this->at('2026-11-09')));
    }

    public function testTheOccurrencesOfAMeetingHeldOnce(): void
    {
        $meeting = $this->world->meetings->schedule($this->group->id(), 'ana', 'Launch', $this->at('2026-12-10 19:00'), duration: 30);

        self::assertSame(['12-10 19:00/19:30'], $this->starts($this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-12-10 19:00'), $this->at('2026-12-10 19:00'))));
        self::assertSame([], $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-12-10 19:01'), $this->at('2026-12-31')));
        self::assertSame([], $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-12-01'), $this->at('2026-12-10 18:59')));
    }

    public function testAnOutsiderDoesNotSeeTheOccurrencesOfAPrivateGroup(): void
    {
        $meeting = $this->weekly();

        try {
            $this->world->meetings->occurrences($meeting->id(), null, $this->at('2026-11-01'), $this->at('2026-12-01'));
            self::fail('A visitor does not see a private group.');
        } catch (MeetingNotFound) {
        }

        $this->expectException(MeetingNotFound::class);
        $this->world->meetings->occurrences($meeting->id(), 'dee', $this->at('2026-11-01'), $this->at('2026-12-01'));
    }

    public function testAVisitorSeesTheOccurrencesOfAPublicGroup(): void
    {
        $group = $this->world->groups->create('ana', 'go', 'Go');
        $meeting = $this->world->meetings->schedule($group->id(), 'ana', 'Launch', $this->at('2026-12-10 19:00'));

        self::assertCount(1, $this->world->meetings->occurrences($meeting->id(), null, $this->at('2026-12-01'), $this->at('2026-12-31')));
        self::assertCount(1, $this->world->meetings->upcoming($group->id(), null, $this->at('2026-12-01'), $this->at('2026-12-31')));
    }

    public function testTheOccurrencesAreBounded(): void
    {
        $meeting = $this->weekly();
        self::assertCount(Meetings::MAX_OCCURRENCES, $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-01-01'), $this->at('2040-01-01'), Meetings::MAX_OCCURRENCES));

        self::assertThrown(InvalidGroup::class, 'A listing of occurrences returns 1 to 500 of them.', fn (): array => $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-01-01'), $this->at('2040-01-01'), Meetings::MAX_OCCURRENCES + 1));
    }

    public function testNoOccurrenceIsAskedFor(): void
    {
        $meeting = $this->weekly();

        $this->expectException(InvalidGroup::class);

        $this->world->meetings->occurrences($meeting->id(), 'bo', $this->at('2026-01-01'), $this->at('2040-01-01'), 0);
    }

    public function testTheUpcomingOccurrencesOfAGroup(): void
    {
        $this->weekly();
        $this->world->meetings->schedule($this->group->id(), 'ana', 'Launch', $this->at('2026-11-10 19:00'), duration: 30);
        $this->world->meetings->schedule($this->group->id(), 'ana', 'Party', $this->at('2026-11-12 19:00'), duration: 60);

        self::assertSame(
            ['11-03 19:00/21:30', '11-10 19:00/21:30', '11-10 19:00/19:30', '11-12 19:00/20:00'],
            $this->starts($this->world->meetings->upcoming($this->group->id(), 'bo', $this->at('2026-11-01'), $this->at('2026-11-14'))),
        );
        self::assertSame(['11-03 19:00/21:30', '11-10 19:00/21:30'], $this->starts($this->world->meetings->upcoming($this->group->id(), 'bo', $this->at('2026-11-01'), $this->at('2026-11-14'), 2)));
    }

    public function testAnOutsiderDoesNotSeeTheUpcomingOccurrences(): void
    {
        $this->expectException(GroupNotFound::class);

        $this->world->meetings->upcoming($this->group->id(), 'dee', $this->at('2026-11-01'), $this->at('2026-11-14'));
    }

    public function testRecordingAttendance(): void
    {
        $meeting = $this->weekly();
        $occurrence = $this->at('2026-11-24 19:00');
        $this->world->events->clear();

        $attendance = $this->world->meetings->record($meeting->id(), 'ana', $occurrence, 'bo', true);

        self::assertSame([$meeting->id(), '2026-11-25T00:00:00Z', 'bo', true, 'ana'], [$attendance->meetingId(), $attendance->occurrence(), $attendance->member(), $attendance->isPresent(), $attendance->recordedBy()]);
        self::assertSame('2026-12-02 10:00', $attendance->recordedAt()->format('Y-m-d H:i'));
        self::assertEquals([new AttendanceRecorded($meeting->id(), '2026-11-25T00:00:00Z', 'bo')], $this->world->events->all());

        $this->world->clock->modify('+1 hour');
        $again = $this->world->meetings->record($meeting->id(), 'ana', $occurrence, 'bo', false);
        self::assertSame($attendance, $again);
        self::assertFalse($again->isPresent());
        self::assertSame('2026-12-02 11:00', $again->recordedAt()->format('Y-m-d H:i'));
    }

    public function testAttendanceIsRecordedOnceTheOccurrenceStarted(): void
    {
        $meeting = $this->world->meetings->schedule($this->group->id(), 'ana', 'Today', $this->at('2026-12-02 10:00'));
        self::assertTrue($this->world->meetings->record($meeting->id(), 'ana', $this->at('2026-12-02 10:00'), 'bo', true)->isPresent());

        $later = $this->world->meetings->schedule($this->group->id(), 'ana', 'Later', $this->at('2026-12-02 10:01'));

        self::assertThrown(InvalidGroup::class, 'Attendance is recorded once the occurrence has started.', fn (): Attendance => $this->world->meetings->record($later->id(), 'ana', $this->at('2026-12-02 10:01'), 'bo', true));
    }

    public function testAttendanceNeedsARealOccurrence(): void
    {
        $meeting = $this->weekly();

        self::assertThrown(InvalidGroup::class, \sprintf('The meeting "%s" has no occurrence at 2026-11-23T19:00:00-05:00.', $meeting->id()), fn (): Attendance => $this->world->meetings->record($meeting->id(), 'ana', $this->at('2026-11-23 19:00'), 'bo', true));
    }

    public function testAttendanceIsForActiveMembers(): void
    {
        $meeting = $this->weekly();

        self::assertThrown(MembershipRefused::class, 'Attendance is recorded for the active members of the group only.', fn (): Attendance => $this->world->meetings->record($meeting->id(), 'ana', $this->at('2026-11-24 19:00'), 'dee', true));
    }

    public function testACoOrganizerDoesNotRecordAttendanceByDefault(): void
    {
        $meeting = $this->weekly();

        self::assertThrown(ActionNotAllowed::class, 'The permission "meetings.attendance" of the group is needed, with its module active.', fn (): Attendance => $this->world->meetings->record($meeting->id(), 'cy', $this->at('2026-11-24 19:00'), 'bo', true));
    }

    public function testTheSpaceGivesTheAttendanceToCoOrganizers(): void
    {
        $meeting = $this->weekly();
        $this->world->spaces->setRoles(Groups::space($this->group->id()), GroupModules::ATTENDANCE, ['organizer', 'co_organizer']);

        self::assertTrue($this->world->meetings->record($meeting->id(), 'cy', $this->at('2026-11-24 19:00'), 'bo', true)->isPresent());
        self::assertCount(1, $this->world->meetings->attendance($meeting->id(), 'cy', $this->at('2026-11-24 19:00')));
    }

    public function testTheAttendanceIsReadByTheOrganizerOnly(): void
    {
        $meeting = $this->weekly();
        $occurrence = $this->at('2026-11-24 19:00');
        $this->world->meetings->record($meeting->id(), 'ana', $occurrence, 'cy', false);
        $this->world->meetings->record($meeting->id(), 'ana', $occurrence, 'bo', true);
        $this->world->meetings->record($meeting->id(), 'ana', $this->at('2026-11-17 19:00'), 'ana', true);

        $read = static fn (array $rows): array => array_map(static fn (Attendance $row): string => $row->member().':'.($row->isPresent() ? 'yes' : 'no'), $rows);
        self::assertSame(['bo:yes', 'cy:no'], $read($this->world->meetings->attendance($meeting->id(), 'ana', $occurrence)));
        self::assertSame(['cy:no'], $read($this->world->meetings->attendance($meeting->id(), 'ana', $occurrence, 1, 1)));

        foreach (['bo', 'cy', 'dee'] as $member) {
            try {
                $this->world->meetings->attendance($meeting->id(), $member, $occurrence);
                self::fail(\sprintf('%s does not read the attendance.', $member));
            } catch (ActionNotAllowed) {
            }
        }

        $this->expectException(InvalidGroup::class);
        $this->world->meetings->attendance($meeting->id(), 'ana', $occurrence, 0);
    }

    public function testTheAttendanceOfNoOccurrenceIsRefused(): void
    {
        $meeting = $this->weekly();

        $this->expectException(InvalidGroup::class);

        $this->world->meetings->attendance($meeting->id(), 'ana', $this->at('2026-11-24 19:01'));
    }
}
