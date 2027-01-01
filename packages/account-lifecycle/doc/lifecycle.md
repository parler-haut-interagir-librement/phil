# The lifecycle

An account goes through three moments: it is active, it is warned, it is erased — and may be deactivated on the way.
An active account has no lifecycle state; a warned one has a `LifecycleState`; an erased one has neither.

## The policy

`LifecyclePolicy` holds every duration, as a `DateInterval`:

| Argument | Default | Role |
|---|---|---|
| `inactivity` | `P2Y` | Inactivity before the warning. |
| `notice` | `P60D` | From the warning that went out to the erasure. |
| `reminders` | `[P30D, P7D]` | Up to 8, before the erasure, the farthest first, each closer than the one before. |
| `deactivateBefore` | none | Deactivates the account that long before the erasure; shorter than the notice. |
| `eraseMode` | `EraseMode::Delete` | What the eraser is asked to do. |
| `relationNotice` | none | A notice at least as long, after the end of a relation. |
| `warnWithoutVerifiedContact` | `false` | Warns an account whose contact is not verified. |

Durations are compared as they fall from one fixed instant, so `P1M` and `P31D` compare the same on every run. A
policy whose durations do not hold together is refused with `InvalidPolicy`.

## The decision

`Lifecycle::decide()` is pure: from an `AccountSnapshot`, its `LifecycleState` or null, whether an exemption applies,
and the moment, it returns a `Decision` — an `Action`, the state that follows, the next moment the account needs a
look and, for a reminder, its index in the policy.

- **Inactivity** counts from the last activity, or from the end of the last relation when it came later.
- **Warning**: once the inactivity is over, the account is warned. The warning keeps its second, without fraction, and
  the erasure falls one notice later — from the real warning, never from the moment it was due.
- **Silent accounts**: without a verified contact, the account goes its way without notices — its state says
  `silent` —, unless a relation ended or the policy warns unverified contacts.
- **Reminders**: each falls its duration before the erasure. When a run missed several, only the closest goes out.
- **Deactivation**: when the policy sets it, the account is deactivated its duration before the erasure.
- **Erasure**: at the erasure date.
- **Reactivation**: activity after the warning, the end of a relation after it, or an exemption brings the account
  back, even past its erasure date, as long as the erasure has not started.

One action per decision: the erasure first, then the deactivation, then a reminder. What is left waits for the next
look. When a changed policy moves the next look of a state, the decision gives the state with its new next look and
the action `None`, and the runner saves it.

## The runner

`LifecycleRunner` carries out the decisions:

- `run($limit = 10_000)` looks at the due states, then at the inactive accounts, by pages of 100 on their identifier,
  each account once and `$limit` at most. It returns a `RunReport`: the accounts looked at, the count of each action,
  the failures by account, and whether the run went through everything.
- `process($accountId)` looks at one account now: after a sign-in, it reactivates a warned account at once.
- `keepAlive($token)` keeps the account a keep-alive token names; see below.

Each action happens before its state is saved, at the revision it was read — `StaleLifecycleState` otherwise. When the
notice, the deactivation or the erasure fails, the state stays as it was and the next run repeats the action: an
action can be repeated, it is never skipped. The eraser and the deactivator must therefore accept an account already
erased or already in the state asked. An account that fails in `run()` is reported in `RunReport::$failures` and the
run goes on with the others.

The erasure is claimed first: the runner saves the state at the stage `Erasing`, over the revision its decision read,
then reads the account again. A keep-alive link or a sign-in that reactivated the account in between makes the claim
stale, and nothing is erased; activity recorded before the claim releases it, and the account is reactivated. Once
claimed, nothing brings the account back — neither activity, nor an exemption, nor a keep-alive link —, and an erasure
that fails is taken up again at the next look.

A state whose account the source no longer knows is removed, unless its erasure has started: the eraser is then called
again. Remove the account's own record last.

## Children's accounts

`AccountSnapshot::$guardians` names the accounts of the adults who answer for a child's account — its parents, its
tutor —, 8 at most, and `AccountSnapshot::$wards` the children's accounts an adult answers for, 32 at most; never the
account itself. The source fills both sides of each link. The exemption rule `SharedGuardianActivity` shares activity
along those links: an active guardian keeps the child's account out of the purge, and an active child keeps its
guardians'. A linked account is active while it is still there and its inactivity is shorter than the policy's, or
while the rule given for linked accounts exempts it — `new ExemptTags('paying')` for a paying parent, say.

```php
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\SharedGuardianActivity;

$exemptions = [
    new ExemptTags('service', 'admin', 'paying'),
    new SharedGuardianActivity($accounts, $clock, $policy, linkedAccountRule: new ExemptTags('paying')),
];
```

The exemption lasts exactly as long as the linked account's activity would, so a kept account is warned as if that
activity were its own: when the last linked account is erased, by the lifecycle or by a deletion request, or goes
inactive in turn, the next run warns it, and it is erased one full notice later, never at once. A warning already sent
to either side decides nothing: a child who comes back reactivates its warned parent at its next look, and a parent
who comes back reactivates its warned child, before any further notice. Only an account's own activity counts, never
the activity it borrows — a child does not keep its siblings through their parent —, so a cycle of links cannot loop;
each account costs one `find()` per link. The link itself — who answers for whom, until when — is the application's,
`phil/delegated-accounts` for instance; the source ends it when the child no longer needs a guardian.

## The keep-alive link

Each notice carries a keep-alive token: `KeepAliveTokens::issue()` signs the account and the second of its warning by
HMAC-SHA-256, under a context that keeps the tokens of one application from another's, in canonical base64url of 395
characters at most. The keys rotate: the first signs, every key verifies, all of them computed and compared in
constant time.

The link leads to a page of the application that posts the token back to `LifecycleRunner::keepAlive()` — never on a
GET, which mail scanners follow. The runner verifies the token, finds the warning it names — the same second —, records
activity through the source, reactivates a deactivated account and removes the state. A token that is not ours, that
names an earlier warning, or that comes once the account is kept or its erasure started keeps nothing: a link followed
twice keeps once.

## Erasure and anonymization

`EraseMode::Delete` is the default: the eraser deletes the account. `EraseMode::Anonymize` asks the eraser to keep
the account's content without the person. Whether the result is anonymized in law — irreversibly, by a documented
process, re-evaluated over time — depends on the application, not on this package: the package never calls the
account anonymized.

## Events

With a dispatcher, the runner dispatches `AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` and
`AccountReactivated`, each with the account identifier and moments only.

An event is sent once, after the action. A listener that fails does not undo it and is not called again: put what must
not be lost on a queue. The logger given to the runner records the account, the event and the class of the error, never
its message, and `RunReport::$undelivered` names the accounts of a run. Outside a run and without a logger, the
exception reaches the caller, and the action stands all the same.
