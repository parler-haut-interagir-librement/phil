# Evaluations

A member's level moves when the application asks for an evaluation: the library compares the member's activity with
the ladder, climbs several levels at once, keeps a level no longer met for its grace, then lowers it. The bundle reads
the activity from the application and runs each change of a member under that member's lock.

## The activity source

The application implements `Application\Contract\ActivitySourceInterface`:

```php
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

final readonly class MemberActivity implements ActivitySourceInterface
{
    public function __construct(private Connection $connection) {}

    public function activityOf(string $member): ?Activity
    {
        $row = $this->connection->fetchAssociative('SELECT joined_at, approved, upheld_90d FROM member_stats WHERE member = ?', [$member]);

        return false === $row ? null : new Activity(new \DateTimeImmutable($row['joined_at']), [
            'approved_contributions' => (int) $row['approved'],
            'upheld_reports_90d' => (int) $row['upheld_90d'],
        ]);
    }

    public function members(?string $after, int $limit): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT member FROM member_stats WHERE member > ? ORDER BY member LIMIT '.$limit,
            [$after ?? ''],
        );
    }
}
```

- `activityOf()` gives the counts the ladder reads, by metric name, or `null` for a member the application does not
  know: that member is left as they stand. Count acts — contributions approved, reports upheld —, never what a
  member reads.
- `members()` lists the members in a stable order, `$limit` at most, after `$after`. The run asks for pages until one
  is empty, shorter than the batch, or does not move past the member the previous page ended with, so a source that
  ignores `$after` cannot loop.

The member is the application's stable identifier — a UUID, an OIDC `sub` —, never an email address: the library
refuses one.

## Evaluating

`Application\Evaluations` is the service to call:

| Method | What it does |
|---|---|
| `evaluate($member)` | Reads the member's activity and decides the level; gives the `TrustChange` when the level moved, or `null` |
| `evaluateAll($batch)` | Evaluates every member the source lists, page after page; gives an `EvaluationReport` |
| `members($batch)` | The members the source lists, page after page, as a generator |
| `grant($member, $level, $by, $reason)` | A floor set by hand: the member stands at least there until released |
| `restrict($member, $level, $by, $reason)` | A ceiling set by hand, applied at once |
| `release($member, $reason)` | Lifts the floor or the ceiling and lets the activity decide again, at once; refused with `ActivityUnavailable` when the source does not know the member |

`EvaluationReport` counts the members evaluated, those whose level changed, and those skipped because the library
refused their identifier or their activity; the others are still evaluated.

Evaluate a member right after an act that counts — a contribution approved, a report upheld — so that a newcomer
gets their first privileges at once. Each change is also dispatched as `TrustLevelChanged` on the Symfony event
dispatcher, with the privileges it opened and closed.

## By message

With symfony/messenger installed, two messages carry identifiers only:

- `EvaluateMember($member)` evaluates one member;
- `EvaluateAllMembers` sends one `EvaluateMember` per member the source lists, so that the workers share the run
  and a failure retries one member, not the run. Without a message bus, it evaluates them in the handler.

Route them to an asynchronous transport for large communities:

```yaml
framework:
    messenger:
        routing:
            Phil\TrustLevelsBundle\Application\Message\EvaluateMember: async
            Phil\TrustLevelsBundle\Application\Message\EvaluateAllMembers: async
```

## On a schedule

Counts over a window, such as `contributions_90d`, fall when a member stops acting, but only an evaluation lowers the
level. With symfony/scheduler installed and `evaluation.schedule.enabled`, the schedule `phil_trust_levels` sends
`EvaluateAllMembers` every period from the configured UTC time:

```sh
bin/console messenger:consume scheduler_phil_trust_levels
```

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_trust_levels`.
The schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts
resumes where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock
`scheduler_phil_trust_levels`, in one worker at a time. After a stop, the evaluations missed meanwhile run once: each
evaluates every member as they stand when it runs. The application's own `scheduler.schedules.phil_trust_levels`
passes over these options:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_trust_levels:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

When the workers of the schedule run on several hosts, give them a pool and a lock store they share, such as Redis or a
database, or each host keeps a state and a lock of its own. A run delivered twice evaluates the members twice, which
changes nothing: a level changes, and its notice is sent, only when the evaluation finds another level.

## By command

With symfony/console installed:

```sh
bin/console phil:trust-levels:evaluate member-7 member-12
bin/console phil:trust-levels:evaluate --batch=200
```

Named members are evaluated one by one, each line saying the change or `unchanged`; without a name, every member is.
The command fails when a member was refused or skipped.

## The lock per member

Two changes of the same member at once would write the last one: an evaluation that read the state before a grant
would drop the grant. Every method of `Evaluations` runs inside `MemberLocksInterface::synchronized()`:

- with symfony/lock and the configured factory, `SymfonyMemberLocks` waits for one lock per member, named by a hash
  of the member so that no identifier reaches the lock store in clear, and releases it when the work ends or fails;
- otherwise, `NoMemberLocks` runs the work at once, which is enough for a single process.

Use a lock store shared by every server — Redis, a database —, not the local file system, when several servers
evaluate members.
