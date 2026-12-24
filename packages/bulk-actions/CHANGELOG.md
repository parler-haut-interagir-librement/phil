# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/bulk-actions` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `BulkResumer` dispatches again the runs that are not over and have saved nothing for a while; call it from a scheduled
  task (see [Execution with Messenger](doc/messenger.md#runs-without-a-message)).
- `BulkRun` has a `revision` and an `activeAt`, the moment of its last save. A run stored by an earlier version is still
  read, at revision 0.

### Changed

- `RunStore::save()` is a conditional write: it stores the run only from the revision that was read, and throws the new
  `RunChanged` otherwise. `RunStore` also has a new method, `idle()`. An application with its own store changes the one
  and adds the other, with a column for the revision, 0 for the rows it has (see
  [Extension points](doc/extension-points.md#the-stores)).
- `BulkRetrier::retry()` takes the moment of the retry as an optional last argument, and throws `RunChanged` when another
  retry of the run came first.

### Security

- The preview no longer reads the label and the values of an item the person may not change: the item is named by its
  identifier, without a `ValueChange`. They were given to the page, marked as refused.
- Two workers executing the same run at once no longer apply the same chunk twice: the second is rolled back.
- A run whose message was lost, because the bus was down or a worker died, no longer waits forever, once `BulkResumer` is
  scheduled.
- A confirmation refused by the access rules, the limits or the check of the change no longer uses up the token.
- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.1.3-alpha - 2026-12-22

### Changed

- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. `InvalidInput`,
  `NothingToRetry`, `AccessDenied`, `RunNotFound`, `ItemRefused` and `VersionConflict` implement
  `Phil\Ddd\Exception\DomainError`: an application catches them with the other errors of the domain in a single `catch`.
  `SelectionUnavailable` and `UnknownAction`, a token that opens nothing and an undeclared action, stay as they were.

### Fixed

- A selection lasts the time set around a change of time, when the clock runs in a timezone that has one: it was an hour
  off.

## 0.1.2-alpha - 2026-12-08

### Changed

- `Run\RunId::generate()` gives a UUID v7 from `symfony/uid`, now required, in lowercase RFC 9562 form (36
  characters, ordered by creation time) instead of 32 random hexadecimal digits; a `RunStore` keeps 36 characters.
  `RunId::fromString()` still reads the 32 digits of a run confirmed before.

## 0.1.1-alpha - 2026-12-01

### Changed

- `ExecuteBulkRunHandler` takes a PSR-20 clock as its third argument, which autowiring passes, and dates each chunk by
  it, or by the global clock of `symfony/clock`, `Clock::get()`, without one, which `ClockSensitiveTrait::mockTime()`
  freezes in a test. Requires `psr/clock` 1 and `symfony/clock` 8.2.

## 0.1.0-alpha - 2026-11-27

### Added

- `Selection`, `SelectionKind` and `FilterCriteria`: a bounded list of identifiers with the version each item had on
  the page, or every item of a filter the repository declares, less the unticked items, read again when the run
  executes.
- `SelectionToken` and `PendingSelection`: a selection filed on the server under the SHA-256 fingerprint of a token of
  32 random bytes, for one person, once, until it expires; every failure is the same `SelectionUnavailable`.
- `ChangeSet`: the fields a bulk edit sets, read from one box per field, so that a field emptied is told apart from a
  field left alone.
- `Target`, `Targets` and `Limits`: targets declared by the configuration, whose class is never read from a request,
  and the bounds of identifiers, items, chunks, samples and lifetimes.
- `BulkSelector`, `BulkPreviewer` and `BulkConfirmer`: the selection, a preview with the count, a sample of old and new
  values, the items the voter refuses and the destructive warning, then a confirmation that uses the token atomically
  and asks the access rules again; `BulkConfirmer::start()` for a caller that showed its own confirmation.
- `BulkExecutor`, `ExecuteBulkRun` and `ExecuteBulkRunHandler`: chunks on a bus whose messages carry the run's
  identifier only, the right asked again, each item's class, voter and version checked, one transaction per chunk with
  the run saved inside it, and each item applied in a transaction of its own when the chunk fails.
- `BulkRun`, `RunId`, `RunStatus`, `ItemOutcome`, `ItemResult` and `Report`: the outcome and reason of each item —
  succeeded, denied, conflict, refused, failed, missing — stored between chunks as JSON-ready arrays, and a run
  stopped when the person loses the right or the action leaves the configuration.
- `ItemContext`: the item's idempotency key, the same for every attempt, for effects recorded in an outbox.
- `BulkRetrier`: the failed items of a finished run run again, and the conflicts when asked, by the person retrying.
- `ExternalSelection`: selections from a data table's rows, with their versions, and from an administration's batch
  action, whose class is compared with the target's.
- The ports `BulkAction`, `ItemRepository`, `Authorizer`, `SelectionStore`, `RunStore`, `Transactions`,
  `RunDispatcher` and `AuditTrail`, and the memory stores `InMemorySelectionStore` and `InMemoryRunStore`.
- The documentation in `doc/`: installation, configuration, selection, preview and confirmation, execution with
  Messenger, security, bridges, extension points, testing and reference.
- The unit tests, a functional test of the whole flow on 1,200 items, and a benchmark of the executor.
- The package skeleton, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
