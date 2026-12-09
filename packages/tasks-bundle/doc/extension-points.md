# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Say who belongs to a team and who manages it | Implement `TeamPolicyInterface` and name the service in `phil_tasks.policy` |
| Keep the boards and tasks elsewhere | Implement `TaskRepositoryInterface` and alias it to your service |
| Notify an assignee, thank a volunteer, feed an activity stream | Listen to the events of the bundle |
| Bound the targets tasks link to | List them in `phil_tasks.target_types` |

## The policy

```php
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;

final readonly class TeamPolicy implements TeamPolicyInterface
{
    public function __construct(private Teams $teams)
    {
    }

    public function canSee(string $member, string $team): bool
    {
        return $this->teams->isMember($team, $member);
    }

    public function canManage(string $member, string $team): bool
    {
        return $this->teams->isLead($team, $member);
    }
}
```

`canSee()` decides who sees the team's boards, works on their tasks and may be assigned one; `canManage()` who creates
the boards, changes their columns and archives them. The policy is asked on every call: a member who leaves the team
no longer sees its boards, and their tasks leave the list of their own tasks.

## The events

Every event carries identifiers only, and is dispatched once the change is saved.

| Event | When |
|---|---|
| `BoardCreated` | A board was created for a team. |
| `TaskCreated` | A task was created. |
| `TaskMoved` | A task moved to another column. |
| `TaskAssigned`, `TaskUnassigned` | An assignee was added to a task, or taken off. |
| `AssigneeFinished` | An assignee finished their share of a task. |
| `TaskCompleted` | A task is done. |
| `TaskReopened` | A done task was opened again. |
| `TaskRecurred` | A repeating task was done and its next occurrence created. |
| `TaskRemoved` | A task was removed. |

## The store

`TaskRepositoryInterface` reads what is stored on every call and writes each board and task conditionally on the
revision it was read at. A store of your own passes `RepositoryContract`, the contract of tests of both stores of the
bundle, by extending it.
