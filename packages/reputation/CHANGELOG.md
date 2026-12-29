# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reputation` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Reputation::correct()` takes a key, `once`: the same correction sent twice under it is recorded once.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-12-02

### Added

- `Reputation`: `recognize()`, once per peer, kind and subject, never one's own contribution; `retract()`, which takes
  back exactly what a recognition gave; the points read from the ledger day after day, capped points up to the daily
  cap, the total never under the floor; `standingOf()` and `pointsOf()`; serial voting annulled for the day once one
  peer's recognitions of the same member reach the threshold; `correct()` by a moderator, up or down, with a reason,
  outside the cap; `markNotHelpful()`, `withdrawNotHelpful()` and `notHelpfulOf()`, a private signal worth no points;
  `historyOf()`, newest first, without the peers; `forgetVoter()` and `forgetMember()` for an erased account.
- `ReputationRules`: 1 to 32 kinds of recognition, starting points and floor of 1, a daily cap of 200, a serial voting
  threshold of 5 and the UTC day by default; `default()` for questions and answers, `fromArray()` for a YAML or JSON
  configuration, strict and bounded; `RecognitionKind`, 1 to 1000 points, capped or not.
- `Entry`, `EntryType`, `Standing`, `HistoryLine` and `ReputationChange`; `Event\ReputationChanged` and
  `Event\SerialVotingDetected`.
- `ReputationMetric`, which adds the reputation to a `phil/trust-levels` activity as a metric.
- `Contract\ReputationStoreInterface` and `InMemoryReputationStore`.
- `Identifier`, for members, kinds, subjects and reasons; `Exception\ReputationExceptionInterface`,
  `InvalidReputation`, `InvalidReputationRules` and `SelfRecognitionRefused`.
- The fuzz target `reputation-rules` and the benchmark `ReputationBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
