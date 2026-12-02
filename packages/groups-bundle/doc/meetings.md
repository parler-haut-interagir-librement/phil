# Meetings

`Phil\GroupsBundle\Application\Meetings` schedules the meetings of a group, gives their occurrences and records who
came. A group enables the module `meetings` of its space to use them: register `GroupModules::meetings()` in the
application's `ModuleRegistry`, and list `meetings` in `default_modules` or enable it per group.

## Permissions

| Permission | Lets | Held by default by |
|---|---|---|
| `meetings.manage` | Schedule, reschedule and cancel meetings | `organizer`, `co_organizer` |
| `meetings.attendance` | Record and read the attendance | `organizer` |

A group changes them through its space, with `Spaces::setRoles()`: a group that trusts its co-organizers with the
attendance gives them `meetings.attendance`. With the module disabled, nobody holds either.

## Scheduling

```php
$meeting = $meetings->schedule(
    $groupId,
    $organizer,
    'Weekly game',
    new DateTimeImmutable('2026-12-08 19:00', new DateTimeZone('America/Toronto')),
    'FREQ=WEEKLY;BYDAY=TU', // null for a meeting held once
    150,                    // minutes, 1 to 1,440
    'Library, room 2',
);
```

| Field | Rule |
|---|---|
| Title | 1 to 200 characters on one line. |
| Start | In a named time zone, as `America/Toronto` or `UTC`; an offset as `-05:00` or an abbreviation as `EST` is refused. |
| Rule | An RFC 5545 `RRULE`, with or without its `RRULE:` prefix, up to 500 bytes; read by `phil/recurrence`. |
| Duration | 1 to 1,440 minutes. |
| Place | 1 to 200 characters, or none. |

The start is kept on the wall clock of its zone: a weekly meeting at 19:00 stays at 19:00 across the change of hour,
and its instant in UTC moves. A group schedules at most 100 meetings. `reschedule()` changes every field but the
group; the attendance already recorded stays under the occurrences it was recorded for. `cancel()` removes the meeting
and its attendance.

## Occurrences

```php
$meetings->occurrences($meetingId, $viewer, $from, $through, 100); // one meeting
$meetings->upcoming($groupId, $viewer, $from, $through, 20);       // every meeting of the group, by start
```

Each `Occurrence` gives its meeting, its start and end in the meeting's zone, and its key: the start in UTC,
`2026-12-09T00:00:00Z`. The occurrences are read by whoever sees the content of the group; for anyone else the meeting
or the group is not found. A call returns 1 to 500 occurrences.

## Attendance

```php
$meetings->record($meetingId, $organizer, $occurrenceStart, $member, true);
$meetings->attendance($meetingId, $organizer, $occurrenceStart, 100, 0);
```

Attendance is recorded for an occurrence the rule gives, once it has started, and for active members only; recording
again replaces the answer and who recorded it. It is read with `meetings.attendance` only: a member never sees who
came. `AttendanceRecorded` carries the meeting, the occurrence key and the member, not the answer.

`Groups::forgetMember()` removes the attendance of a person in every meeting.
