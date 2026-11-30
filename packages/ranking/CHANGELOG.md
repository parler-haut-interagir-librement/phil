# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ranking` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `Ranker`: the key of an entry in a sort, from its public signals and the instant given as now; a list sorted by
  key, then by the most recent publication, then by identifier compared as bytes, at most `maxEntries` per call; the
  named terms of a key; the instant after which a stored decaying key no longer needs refreshing.
- `Sort`: Hot, Active, Scaled, Controversial, Top, Best, New and New Comments, with their published formulas, and
  whether each decays with time.
- `Period`: hour, day, week, month of thirty days, year of 365 days or all, and the earliest publication it keeps.
- `Entry`: identifier, votes for and against, publication, latest activity and community size, bounded.
- `RankingPolicy`: half-life, bump window, horizon, confidence of the Best sort and size of a call, checked.
- `Ranked` and `Explanation`.
- The exceptions `RankingException` and `InvalidInput`.
- The benchmark of sorting a hundred thousand entries and refreshing ten thousand keys.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
