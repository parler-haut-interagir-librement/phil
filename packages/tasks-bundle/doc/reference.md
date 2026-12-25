# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\TasksBundle\PhilTasksBundle` | The bundle: its configuration `phil_tasks` and its services. |
| `Phil\TasksBundle\Application\Boards` | A team's boards: create, get, list, rename, add, rename, limit, move and remove a column, archive, unarchive. Public service. |
| `Phil\TasksBundle\Application\Tasks` | The tasks: create, get, edit, schedule, repeat, move, assign, unassign, finish, complete, reopen, remove. Public service. |
| `Phil\TasksBundle\Application\TaskDetails` | The links of a task and its checklist. Public service. |
| `Phil\TasksBundle\Application\TaskViews` | The board, the calendar, a member's tasks, the tasks of a target. Public service. |
| `Phil\TasksBundle\Application\TaskMaintenance` | Targets removed and renamed, export and erasure of a member. Public service. |
| `Phil\TasksBundle\Application\BoardView` | A board, its columns and their tasks, and whether a column is full. |
| `Phil\TasksBundle\Application\Contract\TeamPolicyInterface` | Who belongs to a team, who manages it. |
| `Phil\TasksBundle\Domain\Model\Board` | A board: team, name, time zone, columns, creator, archive, revision. Table `phil_tasks_boards`. |
| `Phil\TasksBundle\Domain\Model\Task` | A task: column and place, title, description, due date, rule, assignees, links, checklist, completion, revision. Table `phil_tasks_tasks`. |
| `Phil\TasksBundle\Domain\ValueObject\Column` | A column: name, work-in-progress limit, done or not. |
| `Phil\TasksBundle\Domain\ValueObject\Target` | A target: a type and an identifier, and its key `type:id`. |
| `Phil\TasksBundle\Domain\ValueObject\Link` | A task's link to a target, with its label and the moment the target was removed. |
| `Phil\TasksBundle\Domain\ValueObject\ChecklistItem` | An item of a checklist and the moment it was checked. |
| `Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface` | Where the boards and tasks are kept. |
| `Phil\TasksBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\TasksBundle\Domain\Event\BoardCreated` | A board was created. |
| `Phil\TasksBundle\Domain\Event\TaskCreated` | A task was created. |
| `Phil\TasksBundle\Domain\Event\TaskMoved` | A task moved to another column. |
| `Phil\TasksBundle\Domain\Event\TaskAssigned` | An assignee was added to a task. |
| `Phil\TasksBundle\Domain\Event\TaskUnassigned` | An assignee was taken off a task. |
| `Phil\TasksBundle\Domain\Event\AssigneeFinished` | An assignee finished their share. |
| `Phil\TasksBundle\Domain\Event\TaskCompleted` | A task is done. |
| `Phil\TasksBundle\Domain\Event\TaskReopened` | A done task was opened again. |
| `Phil\TasksBundle\Domain\Event\TaskRecurred` | The next occurrence of a repeating task was created. |
| `Phil\TasksBundle\Domain\Event\TaskRemoved` | A task was removed. |
| `Phil\TasksBundle\Domain\Exception\TasksExceptionInterface` | Every exception of the package. |
| `Phil\TasksBundle\Domain\Exception\InvalidTask` | A value breaks the rules of the package. |
| `Phil\TasksBundle\Domain\Exception\BoardNotFound` | No board by that identifier that the member sees. |
| `Phil\TasksBundle\Domain\Exception\TaskNotFound` | No task by that identifier that the member sees. |
| `Phil\TasksBundle\Domain\Exception\ColumnNotFound` | The board has no column by that identifier. |
| `Phil\TasksBundle\Domain\Exception\NotAllowed` | The policy refuses what the member asked. |
| `Phil\TasksBundle\Domain\Exception\LimitReached` | The boards of a team, the tasks of a board, or the limit of a column. |
| `Phil\TasksBundle\Domain\Exception\ConcurrentChange` | Another change went first; nothing was written. |
| `Phil\TasksBundle\Infrastructure\Doctrine\DbalTaskRepository` | The store in Doctrine DBAL. |
| `Phil\TasksBundle\Infrastructure\Doctrine\TaskTables` | The four tables, added to a DBAL schema. |
| `Phil\TasksBundle\Infrastructure\Doctrine\TaskSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository` | The store in memory, for tests. |
| `Phil\TasksBundle\Infrastructure\Policy\OpenTeamPolicy` | The default policy: every member belongs to every team and manages it. |
| `Phil\TasksBundle\Infrastructure\Privacy\TasksPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a member, module `tasks`. |
