# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/scheduled-transitions-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- Batches of transitions — the pages of a launch —, applied together in one transaction, at their moment or by hand,
  or not at all: `Scheduler::scheduleBatch()`, `pendingInBatch()`, `applyBatch()` and `cancelBatch()`, with
  `BatchEntry`. A transition that fails undoes the batch, whose transitions are then retried together. The
  `phil_scheduled_transition` table gains a nullable `batch` column (64), indexed: the application's migrations add it.
- `TransitionStatus::Stale` and `StaleTransition`: a handler throws it for a transition that no longer applies, which is
  classed stale at once and never tried again. `RunReport` counts the stale transitions, and the command prints them.

### Changed

- `WorkflowTransitionHandler` asks `Workflow::can()` before applying: a transition the workflow refuses — the page
  already published by hand — is stale instead of a failed attempt retried until `max_attempts`.
- `phil:scheduled-transitions:run` also fails when a transition was found stale.
- `ScheduledTransitionRepository` gains `pendingInBatch()` and `atomically()`: a store of the application's own
  implements them.

### Fixed

- The claim of a transition lasts the time set around a change of time, when the clock runs in a timezone that has one:
  it was an hour off.

## 0.2.3-alpha - 2026-12-18

### Security

- Refuses `symfony/workflow` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/workflow` `CVE-2026-151742`.

## 0.2.2-alpha - 2026-12-16

### Security

- A transition moved to a later moment after a run selected it now waits for its new moment: the claim checked only
  the status and the claim of the row, so that a publication postponed while a run was going could be applied — the
  page published — before its new date. `ScheduledTransitionRepository::claim()` also checks, in its single `UPDATE`,
  that the moment is still the one the run read and that it has come.

## 0.2.1-alpha - 2026-12-01

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), and of each development
  requirement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).
- The schedule `phil_transitions` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_transitions` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_transitions` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_transitions` passes over these options; the doc says how to share the pool and the lock
  between hosts.

## 0.2.0-alpha - 2026-11-18

The keys of the scheduled transitions compare byte by byte on MySQL and MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `id`, `resource_kind`, `resource_id` and `transition` of `phil_scheduled_transition` take the
  `utf8mb4` character set and the `utf8mb4_bin` collation in the schema the ORM generates, through
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL and SQLite keep their default, which compares bytes already.
- `doctrine/dbal` is required, already required by `doctrine/orm`: `BinaryKeysListener` reads the platform of the
  connection.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the transitions scheduled for the resource `Doc-A`
  were listed and cancelled for `doc-a`.

## 0.1.0-alpha - 2026-11-12

### Added

- The entity `ScheduledTransition`, with the column `claimed_until`; the enum `TransitionStatus`; the exceptions
  `SchedulerException`, `InvalidSchedule` and `NoHandler`; the port `ScheduledTransitionRepository`, which claims a
  due transition in one statement and records an outcome even once the entity manager is closed. Resources are
  `ResourceReference`s of `phil/resource`, a dependency, whose `InvalidResource` a malformed reference throws.
- `Scheduler`, which takes a required `ClockInterface`, claims each transition before applying it so that runs that
  overlap never apply one twice, and stops a run whose handler closed the entity manager once the attempt is saved;
  `TransitionHandler` and `RunReport`.
- `DoctrineScheduledTransitionRepository`, which records an outcome with one `UPDATE` and detaches the transition,
  so that a run costs one statement per transition rather than a flush over the whole batch.
- `PhilScheduledTransitionsBundle`, extension alias `phil_scheduled_transitions`, keys `frequency`, `batch`,
  `max_attempts` and `claim_for`; it wires the container's `clock` service.
- `WorkflowTransitionHandler`, `SubjectResolver` and `Subject`.
- `TransitionsSchedule`, `RunDueTransitions` and its handler.
- `RunTransitionsCommand`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
