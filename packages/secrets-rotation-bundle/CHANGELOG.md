# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/secrets-rotation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Added

- `phil:secrets-rotation:status --format=json`: one object per secret, its version, age, due date, rotation in
  flight and counts of keys, never a key; the exit code is unchanged.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tool `phil-secrets-rotation-status`
  gives a coding agent that report, read by the application's console. `symfony/ai-mate` is suggested, 1.0 beta or
  later. See `doc/commands.md`.

## 0.1.0-alpha - 2026-12-18

### Added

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
