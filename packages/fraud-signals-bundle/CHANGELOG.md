# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/fraud-signals-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilFraudSignalsBundle` and its configuration `phil_fraud_signals`: the policy, its review and hold scores and what
  is observed, every signal until the application sets `policy.observe` to false; country mismatches, card attempts,
  velocity by fact, IP address and email domain lists, each checked at load; the application's own signals by
  autoconfiguration.
- `CacheCounterStore`: the velocity counters in a cache pool every worker shares, each key hashed, counted under its
  lock when the application has a lock factory, and expiring with its window.
- `ListFiles`, `ListSource` and `ListedSignal`: a list read from its file, empty with a warning until it is
  downloaded, and read again when its file changes, without restarting the workers; each version analysed once and
  kept in `cache.system` for every worker; a file replaced whole, through a file of its directory renamed over it.
- `FetchListsCommand`, `phil:fraud-signals:fetch-lists`: every list with an HTTPS address downloaded, 4 MiB at most,
  checked as its signal reads it, then written; a list that fails keeps its file.
- The Flex recipe: the bundle and a configuration that observes.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
