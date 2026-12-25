# phil/tasks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/tasks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/tasks-bundle)

**Run a team's work on kanban boards in Symfony: work-in-progress limits, shared tasks done when every assignee is,
checklists, repeats, links to anything.**

phil/tasks-bundle gives a Symfony application the boards of a team that gets things done together: the organizers of
an event, the volunteers of a club, the editors of a magazine. A board has its columns in order — to do, in progress,
done, or any others —, each with a work-in-progress limit that keeps a column from filling up, and some of them done.
A task moves from one column to another, carries its due date, its description and its checklist of sub-tasks, and is
assigned to the members who will do it. A task shared by several assignees is done once every one of them has
finished their share, and each share is an event of its own. A task can repeat by an iCalendar rule — every Monday,
on the first of each month — and its next occurrence appears once it is done.

A task can be linked to anything the application names by a type and an identifier: a session of a program, a room,
a piece of equipment, a supplier, a member. The bundle never reads those targets; it lists the tasks of one of them
— everything to do about a room — and keeps a link whose target was removed, saying so. The same tasks are seen as a
board, as a calendar of their due dates, as the list of a member's own tasks across boards, or as the tasks of a
target.

It is for any Symfony application whose teams share work: event logistics, a club's chores, an editorial pipeline.
The application says who belongs to a team and who manages it, through one policy; members are stable identifiers,
never email addresses. The bundle keeps its tables in Doctrine DBAL, checks every value where it enters, bounds
every listing, writes each change conditionally on the revision it read so that two members never overwrite each
other, and dispatches events that carry identifiers only.

## Status

| Part | State |
|---|---|
| `Boards`: create with columns, rename, add, rename, limit, move and remove a column, archive | Implemented and tested |
| `Tasks`: create, edit, schedule, repeat, move under the limits, assign, finish a share, complete, reopen, remove | Implemented and tested |
| `TaskDetails`: links to targets of the application, checklist | Implemented and tested |
| `TaskViews`: board, calendar, a member's tasks, the tasks of a target | Implemented and tested |
| `TaskMaintenance`: targets removed or renamed, export and erasure of a member, joined to the requests of `phil/privacy-bundle` by `TasksPrivacy` | Implemented and tested |
| `DbalTaskRepository`, `InMemoryTaskRepository`, the tables added to the schema of the ORM | Implemented and tested, on SQLite |
| Twig templates of the UX kit, drag and drop, example controllers | Not part of the bundle yet: the application writes its pages |
| iCalendar export of the due dates, time tracking, Gantt charts | Not part of the bundle yet |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, enabling the bundle, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Boards and tasks](doc/boards-and-tasks.md) | Columns and limits, moving, assignees and shared tasks, repeats, checklists, views. |
| [Event logistics](doc/event-logistics.md) | Tasks linked to sessions, rooms, equipment and suppliers, for an event. |
| [Extension points](doc/extension-points.md) | The policy, the events, and what the application replaces. |
| [Testing](doc/testing.md) | The bundle's tests and its benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\TasksBundle\PhilTasksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_tasks.yaml
phil_tasks:
    policy: App\Tasks\TeamPolicy
```

```php
$board = $boards->create($managerId, 'event-2027', 'Convention 2027', 'America/Toronto');
$task = $tasks->create($memberId, $board->id(), 'Book the main hall', dueAt: new DateTimeImmutable('2027-01-15 17:00'));
$tasks->assign($memberId, $task->id(), $otherMemberId);
$tasks->move($memberId, $task->id(), $board->columns()[1]->id, 0); // to the top of "In progress"
$view = $views->board($memberId, $board->id());                     // the columns and their tasks
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later, Doctrine DBAL 4.6 or later and phil/recurrence.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
