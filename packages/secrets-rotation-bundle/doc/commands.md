# Commands

The commands need `symfony/console`. None of them prints a key.

## `phil:secrets-rotation:advance [secrets...] [--init]`

What the daily schedule does, on demand: every step that is due for the secrets named, or for the whole inventory. It
initializes the ring of a secret you added: run it at each deployment. It fails when a secret could not advance or a
tester refused its staged key; the others still advance.

When the store holds no ring at all, it fails and creates nothing, since keys lost with their directory look the same.
On a first installation, `--init` says the store is new: give it once, by hand, never in a deployment script.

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

Each secret is compromised on its own: one that fails stops none of the others. The command then fails, names the
secrets whose leaked keys **still serve**, and gives the command to run again for those alone. It also recalls what is
left to do for a secret `after_rewrap` — encrypt again what the compromised keys encrypted — or `forever` — keep
searching under them.

```text
$ bin/console phil:secrets-rotation:compromise --all --force
remember-me: version 4 signs; 3 keys compromised
payments: NOT compromised, its keys still serve: The key ring of secret "payments" does not read: the key ring document is not JSON: Syntax error.
webhooks: version 3 signs; 2 keys compromised
```

## `phil:secrets-rotation:status`

The age of each secret, its due date, its rotation in flight, its keys and compromised keys. It fails when a rotation is
overdue — seven days past its due date and its propagation delay — or when a ring does not read, for a monitor to alert
on; the other secrets are still shown. It warns of a secret that rotates faster than its previous keys retire: its ring
fills, and its rotations stop at 24 keys.

A secret kept `forever` with a `max_age` reaches that limit however slowly it rotates, after 23 rotations: the command
says how many are left, then that they have stopped. Only a compromise then replaces its key. A lookup list that must
rotate for longer needs a longer `max_age`, or none, to rotate on compromise only.

```text
+-------------+---------+------------+------------------+----------+------+-------------+
| Secret      | Version | Age (days) | Due              | Rotation | Keys | Compromised |
+-------------+---------+------------+------------------+----------+------+-------------+
| remember-me | 3       | 30         | 2026-12-31 (due) |          | 2    | 0           |
| payments    | 2       | 12         | on demand        | pending  | 2    | 0           |
+-------------+---------+------------+------------------+----------+------+-------------+
```

With `--format=json`, one object per secret — `secret`, `initialized`, `version`, `age_days`, `due_at`, `due`,
`overdue`, `rotation`, `keys`, `compromised_keys`, `rotations_left`, null unless the secret is kept `forever` with a
`max_age` — and `overdue` for them all; never a key. A secret whose ring does
not read has only `secret` and `error`.

## Symfony AI Mate

The bundle is an extension of [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), the command
line that gives a coding agent the tools of a project, in development: `extra.ai-mate` of its `composer.json` points
Mate at `src/Integration/Mate/` and `config/mate.php`. Once `symfony/ai-mate` is installed (`composer require --dev
symfony/ai-mate`, 1.0 beta or later) and the extension enabled (`vendor/bin/mate discover`), the tool
`phil-secrets-rotation-status` runs `bin/console phil:secrets-rotation:status --format=json` in the project and returns
its report: versions, ages, dates and counts of keys, never a key.

```shell
vendor/bin/mate tools:call phil-secrets-rotation-status
```
