<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use DateTimeImmutable;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Event\AttendanceRecorded;
use Phil\GroupsBundle\Domain\Event\MeetingCancelled;
use Phil\GroupsBundle\Domain\Event\MeetingScheduled;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Exception\MeetingNotFound;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\GroupAccess;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The meetings of groups — once or recurring — their occurrences, and who came.
 *
 * Scheduling needs the permission `meetings.manage` of the group's space, organizers and co-organizers by default;
 * recording and reading the attendance needs `meetings.attendance`, organizers only by default. Both need the module
 * `meetings` active in the space. The occurrences are read by whoever sees the content of the group. The service
 * holds no state between calls.
 */
final readonly class Meetings
{
    /** The most meetings one group schedules. */
    public const int MAX_PER_GROUP = 100;

    /** The most occurrences one call returns. */
    public const int MAX_OCCURRENCES = 500;

    public function __construct(
        private MeetingRepositoryInterface $meetings,
        private GroupRepositoryInterface $groups,
        private Groups $memberships,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param DateTimeImmutable $start    the first start, in a named time zone
     * @param ?string           $rule     an RFC 5545 rule, `FREQ=WEEKLY;BYDAY=TU`; none for a meeting held once
     * @param int               $duration in minutes
     */
    public function schedule(string $groupId, string $by, string $title, DateTimeImmutable $start, ?string $rule = null, int $duration = 120, ?string $location = null): Meeting
    {
        $group = $this->group($groupId);
        $by = $this->permitted($group, $by, GroupModules::MANAGE_MEETINGS);

        if (\count($this->meetings->ofGroup($group->id(), self::MAX_PER_GROUP)) >= self::MAX_PER_GROUP) {
            throw InvalidGroup::because(\sprintf('A group schedules at most %d meetings; cancel one first.', self::MAX_PER_GROUP));
        }

        $meeting = new Meeting(new Ulid()->toBase32(), $group->id(), $title, $start, $rule, $duration, $location, $by);
        $this->meetings->save($meeting);
        $this->events?->dispatch(new MeetingScheduled($meeting->id(), $group->id()));

        return $meeting;
    }

    /**
     * Changes the title, start, rule, duration or place of a meeting. The attendance already recorded stays under the
     * occurrences it was recorded for.
     *
     * @param ?string $rule     an RFC 5545 rule; none for a meeting held once
     * @param int     $duration in minutes
     */
    public function reschedule(string $meetingId, string $by, string $title, DateTimeImmutable $start, ?string $rule, int $duration, ?string $location): Meeting
    {
        [$meeting, $group] = $this->meeting($meetingId);
        $this->permitted($group, $by, GroupModules::MANAGE_MEETINGS);

        $meeting->reschedule($title, $start, $rule, $duration, $location);
        $this->meetings->save($meeting);
        $this->events?->dispatch(new MeetingScheduled($meeting->id(), $group->id()));

        return $meeting;
    }

    /**
     * Cancels a meeting, with its attendance.
     */
    public function cancel(string $meetingId, string $by): void
    {
        [$meeting, $group] = $this->meeting($meetingId);
        $this->permitted($group, $by, GroupModules::MANAGE_MEETINGS);

        $this->meetings->remove($meeting);
        $this->events?->dispatch(new MeetingCancelled($meeting->id(), $group->id()));
    }

    /**
     * The occurrences of a meeting that start from one moment through another, for a person who sees the content of
     * the group; null for a visitor who is signed out.
     *
     * @return list<Occurrence>
     *
     * @throws MeetingNotFound when the person does not see the content of the group
     */
    public function occurrences(string $meetingId, ?string $viewer, DateTimeImmutable $from, DateTimeImmutable $through, int $limit = 100): array
    {
        [$meeting, $group] = $this->meeting($meetingId);

        if (!$this->seesContent($group, $viewer)) {
            throw MeetingNotFound::named($meetingId);
        }

        return $this->between($meeting, $from, $through, $this->limit($limit));
    }

    /**
     * The occurrences of every meeting of a group from one moment through another, in order of their start, for a
     * person who sees the content of the group.
     *
     * @return list<Occurrence>
     *
     * @throws GroupNotFound when the person does not see the content of the group
     */
    public function upcoming(string $groupId, ?string $viewer, DateTimeImmutable $from, DateTimeImmutable $through, int $limit = 20): array
    {
        $group = $this->group($groupId);

        if (!$this->seesContent($group, $viewer)) {
            throw GroupNotFound::named($groupId);
        }

        $limit = $this->limit($limit);
        $occurrences = [];

        foreach ($this->meetings->ofGroup($group->id(), self::MAX_PER_GROUP) as $meeting) {
            array_push($occurrences, ...$this->between($meeting, $from, $through, $limit));
        }

        usort($occurrences, static fn (Occurrence $one, Occurrence $other): int => [$one->start, $one->meetingId] <=> [$other->start, $other->meetingId]);

        return \array_slice($occurrences, 0, $limit);
    }

    /**
     * Records whether an active member came to an occurrence that has started.
     */
    public function record(string $meetingId, string $by, DateTimeImmutable $occurrence, string $member, bool $present): Attendance
    {
        [$meeting, $group] = $this->meeting($meetingId);
        $by = $this->permitted($group, $by, GroupModules::ATTENDANCE);
        $key = $this->occurrence($meeting, $occurrence);

        if ($occurrence > $this->clock->now()) {
            throw InvalidGroup::because('Attendance is recorded once the occurrence has started.');
        }

        $member = Identifier::member($member);

        if (true !== $this->groups->membership($group->id(), $member)?->isActive()) {
            throw MembershipRefused::because('Attendance is recorded for the active members of the group only.');
        }

        $attendance = $this->meetings->attendanceOf($meeting->id(), $key, $member);

        if (!$attendance instanceof Attendance) {
            $attendance = new Attendance($meeting->id(), $key, $member, $present, $by, $this->clock->now());
        } else {
            $attendance->record($present, $by, $this->clock->now());
        }

        $this->meetings->saveAttendance($attendance);
        $this->events?->dispatch(new AttendanceRecorded($meeting->id(), $key, $member));

        return $attendance;
    }

    /**
     * The attendance recorded at an occurrence, for a person who holds `meetings.attendance`.
     *
     * @return list<Attendance>
     */
    public function attendance(string $meetingId, string $by, DateTimeImmutable $occurrence, int $limit = 100, int $offset = 0): array
    {
        [$meeting, $group] = $this->meeting($meetingId);
        $this->permitted($group, $by, GroupModules::ATTENDANCE);
        Identifier::page($limit, $offset);

        return $this->meetings->attendance($meeting->id(), $this->occurrence($meeting, $occurrence), $limit, $offset);
    }

    /**
     * @return list<Occurrence>
     */
    private function between(Meeting $meeting, DateTimeImmutable $from, DateTimeImmutable $through, int $limit): array
    {
        $recurrence = $meeting->recurrence();
        $length = \sprintf('+%d minutes', $meeting->duration());
        $first = $meeting->start();
        $starts = $recurrence?->between($from, $through, $limit) ?? ($first >= $from && $first <= $through ? [$first] : []);

        return array_map(static fn (DateTimeImmutable $start): Occurrence => new Occurrence($meeting->id(), $start, $start->modify($length)), $starts);
    }

    /**
     * The key of an occurrence of the meeting, checked against its rule.
     */
    private function occurrence(Meeting $meeting, DateTimeImmutable $start): string
    {
        if ([] === $this->between($meeting, $start, $start, 1)) {
            throw InvalidGroup::because(\sprintf('The meeting "%s" has no occurrence at %s.', $meeting->id(), $start->format(\DATE_ATOM)));
        }

        return Occurrence::keyOf($start);
    }

    private function seesContent(Group $group, ?string $viewer): bool
    {
        return GroupAccess::seesContent($group, null === $viewer ? null : $this->groups->membership($group->id(), Identifier::member($viewer)));
    }

    private function permitted(Group $group, string $member, string $permission): string
    {
        if (!$this->memberships->allows($group->id(), $member, $permission)) {
            throw ActionNotAllowed::because(\sprintf('The permission "%s" of the group is needed, with its module active.', $permission));
        }

        return $member;
    }

    private function group(string $groupId): Group
    {
        return $this->groups->find(Identifier::id($groupId, 'group')) ?? throw GroupNotFound::named($groupId);
    }

    /**
     * @return array{Meeting, Group}
     */
    private function meeting(string $meetingId): array
    {
        $meeting = $this->meetings->find(Identifier::id($meetingId, 'meeting')) ?? throw MeetingNotFound::named($meetingId);
        $group = $this->groups->find($meeting->groupId()) ?? throw MeetingNotFound::named($meetingId);

        return [$meeting, $group];
    }

    private function limit(int $limit): int
    {
        if ($limit < 1 || $limit > self::MAX_OCCURRENCES) {
            throw InvalidGroup::because(\sprintf('A listing of occurrences returns 1 to %d of them.', self::MAX_OCCURRENCES));
        }

        return $limit;
    }
}
