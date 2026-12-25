<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Contract;

use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Meeting;

/**
 * Where the meetings and their attendance are kept. Each write is saved when the method returns.
 */
interface MeetingRepositoryInterface
{
    public function find(string $id): ?Meeting;

    public function save(Meeting $meeting): void;

    /** Removes the meeting and its attendance. */
    public function remove(Meeting $meeting): void;

    /**
     * The meetings of a group, at most so many.
     *
     * @return list<Meeting>
     */
    public function ofGroup(string $groupId, int $limit): array;

    public function attendanceOf(string $meetingId, string $occurrence, string $member): ?Attendance;

    /**
     * The attendance recorded at an occurrence, by member.
     *
     * @return list<Attendance>
     */
    public function attendance(string $meetingId, string $occurrence, int $limit, int $offset): array;

    public function saveAttendance(Attendance $attendance): void;

    /**
     * The attendance recorded for a person, in every meeting, by meeting then occurrence.
     *
     * @return list<Attendance>
     */
    public function attendanceOfMember(string $member, int $limit, int $offset): array;

    /** Removes everything recorded about a person's attendance, in every meeting. */
    public function forgetMember(string $member): void;

    /**
     * Names someone else wherever a person created a meeting or recorded an attendance; returns how many rows changed.
     * The objects read before may be detached: read them again.
     */
    public function replaceMember(string $member, string $replacement): int;
}
