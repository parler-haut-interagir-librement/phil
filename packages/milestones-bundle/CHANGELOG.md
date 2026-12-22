# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/milestones-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilMilestonesBundle` and its configuration `phil_milestones.goals`: goals counting an amount, people, days from a
  start in a time zone, or an entered value, with 1 to 200 milestones each (threshold, automatic or by the
  administration, published or hidden, reward kept or until the close, label); up to 1,000 goals, checked when the
  container builds.
- `Milestones`: `progress()`, `add()`, `set()`, `refresh()`, `refreshAll()`, `unlock()`, `revoke()` and `close()`,
  each change under the goal's lock; a counter from 0 to 10^15 that locks nothing again when it goes down; goals that
  count days read from the clock.
- The events `MilestoneUnlocked` (from `phil/milestones`), `MilestoneRevoked` and `GoalClosed`, sent once a change is
  saved, with identifiers and dates only.
- `DoctrineGoalStateRepository`: one row per goal in `phil_milestones_goal`, written through the DBAL connection under
  the row's lock, the first insert safe against another request's; `GoalRecord` maps the table for the schema tools.
- The application's events counted toward goals by configuration (`count`), by a fixed step or through
  `CountsTowardGoalsInterface`.
- The Messenger message `CountTowardGoal` and its handler, registered when Messenger is installed.
- The commands `phil:milestones:show`, `phil:milestones:set`, `phil:milestones:unlock` (with `--revoke`),
  `phil:milestones:close` and `phil:milestones:advance`.
- The Twig functions `milestones_goal()`, `milestones_progress()` and `milestones_bar()`, and the accessible progress
  bar template `@PhilMilestones/progress.html.twig`.
- `GoalCatalogInterface` and `GoalStateRepositoryInterface`, to read the goals or keep their counters elsewhere.
- The benchmark `MilestonesBundleBench`: a count under the lock and a progress read, on a goal of 200 milestones.
- The documentation in `doc/`, one file per topic, indexed by the README, with its French twin beside it.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
