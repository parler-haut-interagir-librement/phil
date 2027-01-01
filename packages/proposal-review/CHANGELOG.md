# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/proposal-review` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Fixed

- The review of a reviewer who declared a conflict of interest after scoring no longer counts: it is kept, and left out
  of the score, of the number of reviews and of the most reviews allowed. Standings already computed may change.
- `PairwiseVoting::vote()` refuses the vote a voter already gave on a pair; the other choice replaces it. A repeated vote
  counted each time.

### Changed

- Pairwise scores count the last vote of each voter on each pair, and set aside the votes of a voter who declared a
  conflict with either proposal since: those of a campaign that holds such votes change. The log keeps every vote.

## 0.2.1-alpha - 2026-12-29

### Fixed

- `Scoring::aggregate()`, and with it the score of a `Standing`, no longer depends on the order of the reviews: the
  scores are added in a fixed order and the mean or median is rounded to nine decimals. The same marks given by the
  judges in another order could differ in the last bit and break a tie, so that one entry won an award it should have
  shared.

## 0.2.0-alpha - 2026-12-18

### Added

- `ReviewBoard::revise()`: an author's correction, during submission or review, gives the proposal a new revision and
  sends it back into the review queue, to the reviewers who scored an earlier one too; `Event\ProposalRevised`.
  `Proposal` and `Review` carry their revision; the reviews of earlier revisions stay as history and no longer count in
  the standings, the most reviews or "save and next". A committee annotation is not a revision.

### Changed

- Requires the latest minor of each dependency (`symfony/polyfill-php86` 1.43), and of each development requirement
  (`doctrine/dbal` 4.6).
- The DBAL stores keep a `revision` column in the `proposal` and `review` tables: add it, set to 1, to tables built by
  0.1.0-alpha.

### Security

- Speaker text is rendered escaped: a test fails if a template of the package, or a Twig example of its documentation,
  uses `|raw`, `{% apply raw %}` or `{% autoescape false %}` (pretalx GHSA-5948-5q78-cvg6). The documentation tells
  applications to do the same.
- A corrected proposal no longer keeps the scores given to its earlier text.

## 0.1.0-alpha - 2026-11-20

### Added

- `Campaign`, `Schedule`, `PhaseWindow` and `Phase`: dated, contiguous phases — submission, review, author response,
  deliberation — kept in UTC, read on a PSR-20 clock.
- `Criterion`, `Score` and `Scoring`: weighted criteria on their own scales, a review's score from 0 to 1, and its
  aggregation by mean or median.
- `ReviewPolicy`: blind review, minimum and maximum reviews, `Aggregation`, `Visibility` of the others' reviews,
  assigned reviewers only.
- `ReviewBoard`: proposals entered during submission; conflicts of interest by proposal or by author; manual and
  balanced assignment; reviews checked against the criteria; "save and next"; reviews and authors shown by the policy;
  the author response window; standings sorted by `\SortDirection`; decisions recorded during deliberation and applied
  together.
- `Pairwise\PairwiseVoting`: pairs drawn to balance exposure, never repeated for a voter, conflicts left out; votes in an
  append-only, numbered log; scores by `Pairwise\BradleyTerry`, reproducible from the log.
- Events with identifiers only: `PhaseChanged`, `ReviewSubmitted`, `DecisionRecorded`, `DecisionsApplied`,
  `PairwiseVoteCast`.
- Four store ports under `Contract\`, with adapters in memory and on Doctrine DBAL: tables built from their own schema
  under a checked prefix, identifiers compared byte for byte, instants as UTC text, votes numbered again when another
  request took the number, rows the stores did not write refused.
- Identifiers that look like an e-mail address are refused.
- A benchmark of the standings, the Bradley–Terry fit and the pair draw.
- The documentation in `doc/`: installation, usage, pairwise voting, algorithms and their guarantees, storage, events,
  security, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
