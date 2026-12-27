# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/secrets-rotation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `phil:secrets-rotation:status` warns of a secret kept `forever` with a `max_age`: its ring fills, and its rotations stop
  after 23. It says how many are left, `rotations_left` in JSON, then that they have stopped.

### Changed

- The development requirements name `psr/event-dispatcher` 1.0, which the tests use.

## 0.2.0-alpha - 2026-12-26

### Security

- `phil:secrets-rotation:compromise` stopped at the first secret that failed, and left the next ones with their leaked
  keys. Each secret is now compromised on its own; the command names those whose keys still serve and how to run it
  again.
- A store lost at a deployment was filled with new keys without a word. `phil:secrets-rotation:advance` and the daily
  schedule now refuse a store that holds no ring at all; `--init` says the installation is new.
- The message of an exception thrown by a tester or a store of the application reached the log or the console, where it
  could hold a provider's key. Only its class and place are kept.

### Added

- `KeyRings::readingMaterials()`: every key that ever wrote, compromised ones included, to decrypt or to search a lookup
  list. The documentation advised `materials()`, with which a compromise made that data unreadable.
- `phil:secrets-rotation:compromise` recalls what the compromised keys of an `after_rewrap` or `forever` secret wrote.
- `phil:secrets-rotation:status` warns of a secret that rotates faster than its previous keys retire.

### Changed

- **A first installation runs `phil:secrets-rotation:advance --init`**, once: see [Upgrading](doc/upgrading.md).
- Requires `phil/secrets-rotation` 0.2: no rotation starts in a ring of 24 keys or more.
- `phil:secrets-rotation:status` shows the other secrets when a ring does not read, and fails. In JSON, such a secret
  has only `secret` and `error`.

### Fixed

- A tester, a rewrap progress or a store that threw an exception of its own stopped the advance of the secrets after it.

## 0.1.0-alpha - 2026-12-18

### Added

- `phil:secrets-rotation:status --format=json`: one object per secret, its version, age, due date, rotation in
  flight and counts of keys, never a key; the exit code is unchanged.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tool `phil-secrets-rotation-status`
  gives a coding agent that report, read by the application's console. `symfony/ai-mate` is suggested, 1.0 beta or
  later. See `doc/commands.md`.
- `PhilSecretsRotationBundle` and its configuration `phil_secrets_rotation`: the inventory of `phil/secrets-rotation`
  declared under `secrets`, each secret with its retirement, retirement window, maximal age, propagation delay,
  generator and length, impact, placement, testers and rewrap progress; the durations checked as ISO 8601 when the
  configuration is read.
- The key rings in files of `directory`, `var/secrets-rotation` by default, created on first use for its owner only;
  or, with `store`, in a `KeyRingStoreInterface` of the application's own.
- `KeyRings`, public: the materials of a secret, the current one first, read from the store at each call and never
  written.
- `SecretsAdvancer`: secrets advanced one by one, the steps logged on the `secrets_rotation` channel by name and
  version, a refusal as a warning, a failure as an error by its class and message, never a material nor a trace.
- With `symfony/scheduler`, the daily schedule `phil_secrets_rotation`, stateful, which sends `AdvanceSecrets`;
  `schedule: false` leaves it out.
- With `symfony/console`, the commands `phil:secrets-rotation:advance`, `rotate` (with `--step`), `compromise` (with
  `--whole-ring`, `--all` and `--force`, asking first) and `status`, which fails when a rotation is overdue.
