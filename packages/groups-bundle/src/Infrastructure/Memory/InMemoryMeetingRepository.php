<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Memory;

use Override;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Meeting;

/**
 * The meetings and their attendance in memory, for tests and scripts.
 */
final class InMemoryMeetingRepository implements MeetingRepositoryInterface
{
    /** @var array<string, Meeting> by identifier */
    private array $meetings = [];

    /** @var array<string, array<string, array<string, Attendance>>> by meeting, occurrence, then member */
    private array $attendance = [];

    #[Override]
    public function find(string $id): ?Meeting
    {
        return $this->meetings[$id] ?? null;
    }

    #[Override]
    public function save(Meeting $meeting): void
    {
        $this->meetings[$meeting->id()] = $meeting;
    }

    #[Override]
    public function remove(Meeting $meeting): void
    {
        unset($this->meetings[$meeting->id()], $this->attendance[$meeting->id()]);
    }

    #[Override]
    public function ofGroup(string $groupId, int $limit): array
    {
        $meetings = array_values(array_filter($this->meetings, static fn (Meeting $meeting): bool => $groupId === $meeting->groupId()));

        return \array_slice($meetings, 0, $limit);
    }

    #[Override]
    public function attendanceOf(string $meetingId, string $occurrence, string $member): ?Attendance
    {
        return $this->attendance[$meetingId][$occurrence][$member] ?? null;
    }

    #[Override]
    public function attendance(string $meetingId, string $occurrence, int $limit, int $offset): array
    {
        $rows = $this->attendance[$meetingId][$occurrence] ?? [];
        ksort($rows, \SORT_STRING);

        return \array_slice(array_values($rows), $offset, $limit);
    }

    #[Override]
    public function saveAttendance(Attendance $attendance): void
    {
        $this->attendance[$attendance->meetingId()][$attendance->occurrence()][$attendance->member()] = $attendance;
    }

    #[Override]
    public function attendanceOfMember(string $member, int $limit, int $offset): array
    {
        $rows = [];

        foreach ($this->attendance as $occurrences) {
            foreach ($occurrences as $attendance) {
                if (isset($attendance[$member])) {
                    $rows[] = $attendance[$member];
                }
            }
        }

        usort($rows, static fn (Attendance $one, Attendance $other): int => [$one->meetingId(), $one->occurrence()] <=> [$other->meetingId(), $other->occurrence()]);

        return \array_slice($rows, $offset, $limit);
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        foreach ($this->attendance as $meetingId => $occurrences) {
            foreach (array_keys($occurrences) as $occurrence) {
                unset($this->attendance[$meetingId][$occurrence][$member]);
            }
        }
    }

    #[Override]
    public function replaceMember(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ([[$this->meetings], ...$this->attendance] as $occurrences) {
            foreach ($occurrences as $rows) {
                foreach ($rows as $row) {
                    if ($row->replaceMember($member, $replacement)) {
                        ++$changed;
                    }
                }
            }
        }

        return $changed;
    }
}
