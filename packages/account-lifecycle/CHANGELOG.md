# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/account-lifecycle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading:** give a logger to `LifecycleRunner`, its last argument, and add `RunReport::$undelivered` to an alert
that reads `failures`: a listener that fails is no longer there.

### Security

- An erasure that failed after it had removed the account is taken up again at the next run. The state was dropped
  because the account was gone, and what the eraser had left stayed for good.

### Added

- `RunReport::$undelivered` names the accounts whose event a listener failed to take, and `LifecycleRunner` takes a
  PSR-3 logger, which records it. The package now requires `psr/log`.

### Changed

- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. The events
  `AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountReactivated` and `AccountErased` implement
  `Phil\Ddd\Event\DomainEvent`, whose `occurredAt()` gives their `occurredAt`. `InvalidAccount` implements
  `Phil\Ddd\Exception\DomainError`; `InvalidPolicy`, `InvalidKeys` and `StaleLifecycleState`, settings and a concurrent
  write, stay as they were.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A listener that fails no longer makes the account a failure of the run: the action was done, and is counted.

## 0.1.1-alpha - 2026-12-16

### Security

- A stale decision no longer erases a reactivated account: the runner erased with a decision taken before a
  keep-alive link or a sign-in, and checked the revision only when it removed the state, after the erasure. It now
  claims the erasure first — the state saved at the new stage `Stage::Erasing`, over the revision read, stale once
  the account is reactivated —, then reads the account again, and lets go when activity came in between. Once
  claimed, neither activity, nor an exemption, nor a keep-alive link brings the account back, and an interrupted
  erasure finishes at the next look; `LifecycleState::erasing()` gives the claimed state.

## 0.1.0-alpha - 2026-12-11

### Added

- `LifecyclePolicy`: inactivity before the warning (two years by default), notice before the erasure (sixty days),
  up to 8 reminders the farthest first (thirty and seven days), optional deactivation, erase mode (`Delete` by
  default), a longer notice after the end of a relation, warning of unverified contacts (off by default); durations
  compared from one fixed instant.
- `Lifecycle::decide()`, pure: the notice counted from the warning that went out, kept to the second; missed reminders
  skipped for the closest; activity, the end of a relation or an exemption after the warning reactivating the account
  until its erasure; silent accounts without a verified contact, unless a relation ended; one action per decision, the
  erasure first, then the deactivation, then a reminder; the next look moved when the policy changed.
- `LifecycleRunner`: `run()` over the due states then the inactive accounts by pages of 100, `$limit` accounts at most,
  each once, a source that does not move its cursor stopped; `process()` after a sign-in; `keepAlive()` on POST. Each
  action before its state, saved at the revision read; a failed account reported and replayed by the next run.
- `KeepAliveTokens`: HMAC-SHA-256 under a context, bound to the account and to the second of its warning, canonical
  base64url of 395 characters at most, 1 to 32 rotating keys of 32 bytes or more verified in constant time; keys hidden
  from dumps, PHP serialization refused.
- `AccountSnapshot`, `LifecycleState`, `Decision`, `Notice`, `KeepAliveClaim`, `RunReport`, `Action`, `Stage`,
  `EraseMode` and `NoticeKind`.
- `Contract\AccountSourceInterface`, `LifecycleStateStoreInterface`, `NoticeSenderInterface`, `EraserInterface`,
  `DeactivatorInterface` and `ExemptionRuleInterface`; `InMemoryLifecycleStateStore` and `ExemptTags`.
- `AccountSnapshot::$guardians` (8 at most) and `$wards` (32 at most), never the account itself, and the exemption
  rule `SharedGuardianActivity`: the activity of a child keeps its guardians and the activity of a guardian keeps the
  child, a warning already sent deciding nothing; an account warned with the full notice once the last linked account
  is erased or inactive; only an account's own activity counts, one level deep.
- `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` and `AccountReactivated`, identifiers
  only.
- `Exception\AccountLifecycleExceptionInterface`, `InvalidPolicy`, `InvalidAccount`, `InvalidKeys` and
  `StaleLifecycleState`.
- The fuzz target `keep-alive-token` and the benchmark `LifecycleBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
