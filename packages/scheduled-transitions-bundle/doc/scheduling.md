# Scheduling

A transition is a name — `publish`, `unpublish`, `archive`: lower-case letters, digits and `_` — applied to a
resource, known by its kind and identifier, at a moment.

| Method | What it does |
|---|---|
| `schedule($resource, $transition, $at)` | Plans it; the same transition already pending for the resource is moved instead, unless it is in a batch |
| `cancel($resource, $transition)` | Cancels one pending transition, or all of the resource's; returns how many |
| `pendingFor($resource)` | Its pending transitions, soonest first |
| `runDue($limit)` | Applies those due, oldest first, at most so many; a `RunReport` of the applied, the failed and the stale |
| `scheduleBatch($batch, $at, ...$entries)` | Plans transitions together at the batch's moment, or moves the batch ([Batches](#batches)) |
| `pendingInBatch($batch)` | A batch's pending transitions |
| `applyBatch($batch)` | Applies a batch now, by hand, all of it or none of it |
| `cancelBatch($batch)` | Cancels a batch's pending transitions; returns how many |

```php
$page = ResourceReference::of('page', $page->id);
$scheduler->schedule($page, 'publish', new DateTimeImmutable('2026-11-09 09:00', new DateTimeZone('America/Toronto')));
$scheduler->schedule($page, 'unpublish', new DateTimeImmutable('2026-12-09 09:00', new DateTimeZone('America/Toronto')));
```

## Attempts

A handler that throws is a failed attempt: its message is kept in `lastError()` and the transition stays pending, to
be tried at the next run, until `max_attempts` is reached — then it is `failed`, and never tried again. A transition
no handler applies fails the same way. A transition done, failed, cancelled or stale no longer changes.

A handler that throws `StaleTransition` says that the transition no longer applies — its workflow refuses it, the page
having been published by hand —: another attempt would be refused the same way, so the transition is `stale` at once,
its reason in `lastError()`, and never tried again. `WorkflowTransitionHandler` asks `Workflow::can()` before applying.

## Batches

A batch is the pages of a launch, published together: its transitions are applied in one transaction, at the batch's
moment or by hand, or none of them is. A batch is named by the application — `spring-launch`, a UUID: 1 to 64
lower-case letters, digits, `.`, `-` and `_` —.

```php
$scheduler->scheduleBatch('spring-launch', new DateTimeImmutable('2027-03-20 09:00', new DateTimeZone('America/Toronto')),
    BatchEntry::of(ResourceReference::of('page', 'spring'), 'publish'),
    BatchEntry::of(ResourceReference::of('news', '42@fr'), 'publish'),
    BatchEntry::of(ResourceReference::of('page', 'winter'), 'unpublish'),
);

$scheduler->applyBatch('spring-launch'); // now, before its moment
```

- **Its moment.** Every transition of a batch shares it: `scheduleBatch()` moves the batch's pending transitions to the
  moment given, and adds the entries; called without entries, it moves the batch. A transition already pending on its
  own joins the batch. One pending in another batch is refused, and nothing is changed; `schedule()` refuses to move a
  transition of a batch alone.
- **All or nothing.** A run that reaches one transition of a batch claims the whole of it, then applies every
  transition in one transaction of the entity manager, with the handlers' own flushes. A batch partly held by another
  run is let go of and left for a later run. When a handler throws, the transaction is rolled back — what the
  transitions before it saved is undone — and every transition of the batch counts the attempt, the culprit's message
  kept for it and named for the others. The batch is then retried together, until `max_attempts`; when the handler
  found its transition stale, the whole batch is stale. Doctrine closes the entity manager when it rolls back: the run
  stops there, as after a failed flush ([running.md](running.md#when-a-handler-breaks-the-entity-manager)).
- **The limit of a run.** A batch is applied whole, even past the run's limit.
