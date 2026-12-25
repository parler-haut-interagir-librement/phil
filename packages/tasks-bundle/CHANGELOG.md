# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/tasks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `TasksPrivacy` joins the requests of a person: the export of the
  boards they created and of the tasks they created or are assigned to, without the other assignees, and their erasure.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-12-11

### Added

- A team's kanban boards, created and changed by those who manage the team and seen by those who belong to it, by
  `TeamPolicyInterface`; `OpenTeamPolicy` by default. A board has 1 to 20 columns in order, names unique whatever
  their case, always one that is not done; 100 boards per team by default, archived ones included.
- Work-in-progress limits of 1 to 999 tasks per open column: a task that would enter a column at its limit is
  refused with `LimitReached`; a done column has no limit; a column is taken away once empty.
- Tasks with a title, a description of 10,000 characters, a due date and a place in their column; created at the
  bottom of a column, moved to a place in any column of the board, the others renumbered; 1,000 tasks per board by
  default.
- Done columns: a task that enters one is completed, one completed goes to the board's first done column, and one
  that leaves the done columns for an open one is reopened.
- Assignees, members of the team, 20 per task: each finishes their share, with an event of their own, and a task
  shared by several is completed once every one has finished.
- Repeats by an RFC 5545 rule read by phil/recurrence, counted from the first due date on the board's wall clock:
  the next occurrence is created at the bottom of the first open column once the task is done, the occurrences missed
  while it was late skipped, and the task done stops repeating.
- Links to any target of the application, 20 per task, with the title the target had; `target_types` to bound the
  types; a target removed or renamed keeps its links, which say so.
- A checklist of 50 sub-tasks per task, each checked with its moment.
- The views of the same tasks: the board and its columns, the calendar of the due dates, a member's own tasks across
  boards, the tasks of a target; every listing bounded to 200 rows.
- Every change of a board or a task conditional on the revision it read: `ConcurrentChange` when another went first.
  The changes of a board's tasks run in one transaction that first writes the board.
- PSR-14 events with identifiers only: `BoardCreated`, `TaskCreated`, `TaskMoved`, `TaskAssigned`, `TaskUnassigned`,
  `AssigneeFinished`, `TaskCompleted`, `TaskReopened`, `TaskRecurred`, `TaskRemoved`.
- The export of what the bundle keeps of a member for an access request, and their erasure: taken off every task,
  no longer the creator of a board or a task.
- `DbalTaskRepository` on four tables added to the schema the ORM generates, keys compared byte by byte on MySQL,
  instants in `datetime_utc_immutable` columns; `InMemoryTaskRepository`, reset between requests; one contract of
  tests for both.
- The configuration `phil_tasks`, the documentation in `doc/`, an example for event logistics, and a benchmark.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_tasks.yaml`, its team policy commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
