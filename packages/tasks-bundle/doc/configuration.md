# Configuration

```yaml
# config/packages/phil_tasks.yaml
phil_tasks:
    enabled: true
    store: doctrine
    connection: default
    policy: App\Tasks\TeamPolicy
    target_types: [session, room, equipment, supplier]
    max_boards_per_team: 100
    max_tasks_per_board: 1000
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `store` | `doctrine` | Where the boards and tasks are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `policy` | `null` | The service, a `TeamPolicyInterface`, that says who belongs to a team and who manages it; when null, every member belongs to every team and manages it. |
| `target_types` | `[]` | The target types tasks link to, each 1 to 64 lowercase ASCII letters, digits, `.`, `_` or `-`, starting with a letter; every type when empty. |
| `max_boards_per_team` | `100` | The most boards a team keeps, archived ones included, from 1 to 1,000. |
| `max_tasks_per_board` | `1000` | The most tasks a board holds, done ones included, from 1 to 10,000. |

## The bounds that do not change

| Bound | Value |
|---|---|
| Columns of a board | 1 to 20, one at least not done |
| Work-in-progress limit of a column | 1 to 999, or none; none on a done column |
| Assignees of a task | 20 |
| Links of a task | 20 |
| Items of a checklist | 50 |
| Rows of a listing | 1 to 200 |
| Board name, column name, title, item | 100, 50, 200 and 200 characters |
| Description | 10,000 characters, line breaks allowed |
