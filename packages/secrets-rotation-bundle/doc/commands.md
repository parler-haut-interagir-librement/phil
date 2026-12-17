# Commands

The commands need `symfony/console`. None of them prints a key.

## `phil:secrets-rotation:advance [secrets...]`

What the daily schedule does, on demand: every step that is due for the secrets named, or for the whole inventory. It
initializes the rings the store does not hold yet: run it at each deployment. It fails when a secret could not advance
or a tester refused its staged key.

```text
$ bin/console phil:secrets-rotation:advance
remember-me: created, staged, promoted; version 4 signs
webhooks: nothing due; version 2 signs
payments: created, waiting (key 3 waits to be placed, then staged); version 2 signs
```

## `phil:secrets-rotation:rotate <secret> [--step=create|stage|test|promote|retire]`

Without a step, a rotation starts now, before its due date, and goes as far as `advance()` takes it: a key that must be
placed by a person, or wait for its propagation delay, is taken further by later steps or by the schedule. With a step,
only that step: `stage` once the pending key is placed with a provider, `test` to ask the testers without promoting.

```text
$ bin/console phil:secrets-rotation:rotate payments
payments: version 2 signs; key 3 is pending (key 3 waits to be placed, then staged)
$ bin/console phil:secrets-rotation:rotate payments --step=stage
payments: version 2 signs; key 3 is staged
```

## `phil:secrets-rotation:compromise [secrets...] [--whole-ring] [--all] [--force]`

A secret whose current key leaked: another key signs at once, with no propagation delay, and the compromised key never
signs nor verifies again; what it signed is refused from then on. With `--whole-ring`, every key the ring holds is taken
as known. With `--all`, every initialized secret of the inventory, its whole ring: the server itself was breached. The
command asks first, unless `--force`; without an answer, nothing is compromised.

## `phil:secrets-rotation:status`

The age of each secret, its due date, its rotation in flight, its keys and compromised keys. It fails when a rotation is
overdue — seven days past its due date and its propagation delay —, for a monitor to alert on.

```text
+-------------+---------+------------+------------------+----------+------+-------------+
| Secret      | Version | Age (days) | Due              | Rotation | Keys | Compromised |
+-------------+---------+------------+------------------+----------+------+-------------+
| remember-me | 3       | 30         | 2026-12-31 (due) |          | 2    | 0           |
| payments    | 2       | 12         | on demand        | pending  | 2    | 0           |
+-------------+---------+------------+------------------+----------+------+-------------+
```
