# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/milestones` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `Milestone`: an identifier, a threshold of 1 or more, how it unlocks, whether the public sees it before, and whether
  its reward outlasts the goal; whether a value reaches it, and how far a value is towards it.
- `CounterKind`, `Unlock`, `Visibility` and `RewardTerm`: what a goal counts, automatic or by administration,
  published or hidden, kept or until the close.
- `Counter::dayOf()`: the day of a goal from its start, in calendar days of the start's time zone.
- `Goal`: a counter and up to 200 milestones ordered by threshold; `advance()` unlocks the automatic milestones
  reached, `unlock()` unlocks any milestone by an administrator's decision, and `progress()` tells where the goal
  stands.
- `Advance` and `MilestoneUnlocked`: the unlocks to store and one event per milestone unlocked, with identifiers only.
- `Progress`: the milestones reached, unlocked, awaiting approval and visible, the next milestone, what the counter
  still needs and how far it is, the rewards that hold, and whether the goal is complete.
- `Unlocks`: the instant each milestone unlocked and the instant the goal closed, first instants kept, withdrawn by
  hand only, stored as a short JSON text read back within a size limit and refused when damaged.
- `ProductionThreshold` and `ProductionStatus`: an item made only on enough orders before a deadline, open, confirmed
  or cancelled, with the orders still missing.
- The exceptions `InvalidMilestone` and `InvalidUnlock`, under `MilestonesExceptionInterface`.
- The fuzz target of the stored unlocks, and the benchmark of a goal of 200 milestones advanced and shown.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
