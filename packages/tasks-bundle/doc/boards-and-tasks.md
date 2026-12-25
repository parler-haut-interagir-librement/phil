# Boards and tasks

## Boards and their columns

A board belongs to a team, which the application names: `event-2027`, `club-42`. Only those who manage the team
create its boards and change their columns; those who belong to it see the boards and work on their tasks. A board of
a team the member does not belong to answers as an unknown one.

```php
$board = $boards->create($managerId, 'event-2027', 'Convention 2027', 'America/Toronto', [
    ['name' => 'Backlog'],
    ['name' => 'This week', 'wip' => 8],
    ['name' => 'Doing', 'wip' => 3],
    ['name' => 'Done', 'done' => true],
]);
```

Without columns, a board gets "To do", "In progress" and "Done". The names are the application's to translate. A board
has 1 to 20 columns, with names unique whatever their case, and always keeps one that is not done: the first of them is
where work starts. Whether a column is done is set when it is added.

`addColumn()`, `renameColumn()`, `limitColumn()`, `moveColumn()` and `removeColumn()` change the columns; a column is
taken away only once empty. `archive()` takes a board out of the team's list without touching its tasks; an archived
board takes no new task, and `unarchive()` brings it back.

## Work-in-progress limits

A column that is not done can hold at most so many tasks, from 1 to 999. A task created in a column at its limit, or
moved into it, is refused with `LimitReached`, and nothing changes. A limit set below the tasks a column already holds
is kept: no task enters until enough have left. A done column has no limit: finished work never waits for room.
`BoardView::isFull()` tells the page which columns take no more.

## Tasks and their places

```php
$task = $tasks->create($memberId, $boardId, 'Book the main hall', description: 'Two quotes at least', dueAt: $due);
$tasks->move($memberId, $task->id(), $doingColumnId, 0);
```

A task is created at the bottom of a column, the board's first open column by default. `move()` puts it at a place,
from 0 at the top, in any column of its board, the bottom when the place is past the end; the tasks of both columns are
renumbered so that their places follow each other. `edit()`, `schedule()` and `remove()` change the rest.

## Done, shared and reopened

A task is done in one of three ways: `complete()`, a move into a done column, or the last assignee who finishes their
share. A task completed in an open column goes to the bottom of the board's first done column. A task completed that
moves from a done column to an open one is reopened, and `reopen()` sends a task from a done column to the bottom of
the board's first open column.

```php
$tasks->assign($memberId, $taskId, 'member-7');
$tasks->assign($memberId, $taskId, 'member-9');
$tasks->finish('member-7', $taskId);  // AssigneeFinished: the task is still open
$tasks->finish('member-9', $taskId);  // AssigneeFinished, then TaskCompleted
```

A task has at most 20 assignees, each a member of the board's team. Each finishes their own share, with an event of
their own, so that the application can thank each one. Taking off the only assignee who had not finished completes
the task. A task reopened has no assignee finished.

## Repeats

```php
$tasks->schedule($memberId, $taskId, new DateTimeImmutable('2027-01-04 09:00', new DateTimeZone('America/Toronto')));
$tasks->repeat($memberId, $taskId, 'FREQ=WEEKLY;BYDAY=MO');
```

A task with a due date repeats by an RFC 5545 rule, read by phil/recurrence: daily, weekly, monthly or yearly, by
weekday, by day of the month, until a date or so many times. The rule counts from the due date it was set on, on the
board's wall clock: a weekly task at 9:00 in Toronto stays at 9:00 across changes of time.

When a repeating task is done, its next occurrence is created at the bottom of the board's first open column, even when
that column is at its limit: same title, description, rule, assignees, links and checklist, nobody finished, nothing
checked, due at the next occurrence after its due date and after the moment it was done, so that the occurrences missed
while it was late are skipped. The task done stops repeating: reopening it creates no second series. Once the rule has
ended, no occurrence follows. A board at its bound of tasks refuses the completion with `LimitReached`.

## Checklists and links

```php
$details->addItem($memberId, $taskId, 'Call the caterer');
$details->checkItem($memberId, $taskId, 0);
$details->link($memberId, $taskId, new Target('room', 'main-hall'), 'Main hall');
```

A checklist holds 50 items, each checked with its moment, by its place from 0. A task links to 20 targets of the
application, each a type and an identifier, with the title it had; [Event logistics](event-logistics.md) shows what
they are for.

## The views

| View | Call | What it answers |
|---|---|---|
| Board | `TaskViews::board()` | The columns in order, each with its tasks from the top, and whether it is full. |
| Calendar | `TaskViews::calendar()` | The tasks of a board due from a moment to another, the earliest first. |
| A member's tasks | `TaskViews::assignedTo()` | The open or done tasks the member is assigned to, those due first, on boards of their teams. |
| A target's tasks | `TaskViews::linkedTo()` | The tasks linked to a target that the member sees, by identifier, a page after another. |

Every listing returns 1 to 200 rows.

## Two members at once

Each change reads the board or the task, changes it and writes it conditionally on the revision it read. When another
member's change went first, the write throws `ConcurrentChange` and nothing is written: read again and retry. The
changes that touch the places of a board's tasks — create, move, complete, reopen, remove — first write the board in
the same transaction, so that two of them never interleave and a limit is never passed by two moves at once.

## Export and erasure

`TaskMaintenance::export($member)` gives the boards a member created and the tasks they created or are assigned to;
`forget($member)` takes them off every task and every board, which stay with their team without a creator.

With phil/privacy-bundle installed, `TasksPrivacy` does both in a person's access and erasure requests, as the module
`tasks`, with nothing to configure. Its export names no other assignee. What someone wrote about a person in a title, a
description or a checklist is text of the team: the team corrects it.
