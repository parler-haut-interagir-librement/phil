# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/spaced-repetition` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `Scheduler`: a review applied at the instant given, with its log; the four answers previewed; the probability of
  recall; a card forgotten back to new; a card's logs replayed under the current parameters, at most 100,000 per call.
- Learning and relearning steps, intervals in whole days from one day to the maximum, spread from three days by a
  stateless source, same-day reviews, and a skewed clock counted as no time elapsed.
- `Fsrs`: the FSRS-6 formulas from their published description — recall, interval, initial and next stability and
  difficulty, recall, lapse and same-day stability —, bounded.
- `Parameters`: the published FSRS-6 default weights, the bounds of each weight, nineteen-weight FSRS-5 vectors read,
  desired retention from 0.7 to 0.99, maximum interval, steps, spread and same-day switches, checked.
- `Card`, `CardState`, `Rating`, `Memory`, `ReviewOutcome` and `ReviewLog`, with their invariants.
- `ReviewQueue`: learning cards due first, then due reviews the most likely forgotten first, then new cards, within
  their limits and at most 100,000 cards per call.
- `JsonCodec`: cards and logs as versioned JSON naming their algorithm, every field checked, within a size limit.
- `Fuzz\FuzzSourceInterface` and `Fuzz\HashedFuzz`.
- The exceptions `SpacedRepetitionExceptionInterface`, `InvalidInput` and `InvalidEncoding`.
- The fuzz target of the codec, and the benchmark of reviews, of the queue and of decoding.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
