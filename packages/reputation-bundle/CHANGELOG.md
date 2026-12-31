# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reputation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles. Until the package is launched
publicly, split to its public repository, this file keeps one "Added" section that describes the current state.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- The development requirements take `phil/qa-bundle` 0.5, its latest security release, and no earlier one.
- Refuses `phil/qa-bundle` before 0.5, its latest security release, when installed.

## 0.1.0-alpha - 2026-12-29

### Added

- `phil/reputation` wired in Symfony: the rules from the configuration, and `Recognitions` for every change, under a
  lock per member and in one transaction, its events dispatched after the commit; a listener that fails is logged.
- The ledger in Doctrine, in the table `phil_reputation_entry`; no total is stored.
- `Standings`, the points of a member in cache, dropped when they change.
- The member's own page: points, rules, history and private "not helpful" signals.
- Pages that work without a script, drawn with the recipes `skip-link`, `table` and `timeline` of `phil/ux-kit-bundle`.
- The moderators' pages: a member's reputation with the form that corrects it, once however often it is
  sent, and the serial votes annulled lately.
- `SubjectDirectoryInterface`, by which the application says which contributions a reader may see; every other one is
  hidden from the histories.
- The reputation as a metric of `phil/trust-levels-bundle`, and an evaluation when the points of a member move.
- A report to `phil/moderation-bundle` for a peer who votes in series.
- The recognitions of `phil/qa-bundle` under the same lock.
- The export and the erasure of `phil/privacy-bundle`.
- The Flex recipe, the pages in English and French, the documentation in `doc/` and its French mirror.
