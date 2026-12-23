# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/peer-review` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.1-alpha - 2026-12-22

### Changed

- Requires `phil/proposal-review` 0.2, the minor version published on 2026-12-18, and no earlier one.

## 0.1.0-alpha - 2026-11-29

### Added

- `Activity`, `ActivityPolicy`, `Schedule`, `PhaseWindow` and `Phase`: an activity's dated phases — submission, an
  optional calibration, assessment and grading, without a gap —, one rubric of `phil/proposal-review` criteria for every
  assessment, and the policy of reviews and grades.
- `PeerReview`: works handed in during submission, one per author; reviewers allocated at random once, or by hand;
  calibration attempts; peer, self and teacher assessments, each in its phase; feedback for authors from grading on,
  anonymous unless the policy reveals reviewers; the grades.
- `Allocator` and `Conflict`: the balanced allocation drawn from a seed, every work and every reviewer with the number
  asked, never an author's own work nor a declared conflict, at most 64 shuffles and 10,000 works.
- `Calibration\CalibrationPolicy`, `Example`, `CalibrationAttempt` and `CalibrationStatus`: pre-graded examples, the
  distance of each attempt from the reference, the tolerance and the attempts, the reference shown once an example is
  settled, and a required calibration before assessing peers.
- `Grading\Grader`, `Grades`, `WorkGrade`, `ReviewQuality`, `ParticipantGrade`, `Basis` and `Distance`: the grade of a
  work from the teachers or the peers, the quality of a review from its distance to a reference under a `Strictness`,
  reviews without enough comparisons left ungraded, and the final grade weighted by the policy.
- `Submission`, `Allocation`, `Assessment`, `AssessmentKind` and `Feedback`, with opaque identifiers that are never email
  addresses and bounded references and comments.
- The `Contract\PeerReviewStore` port and `Memory\InMemoryPeerReviewStore`.
- The events `SubmissionReceived`, `ReviewersAllocated`, `CalibrationAttempted` and `AssessmentSubmitted`, carrying
  identifiers only.
- The exceptions `PeerReviewException`, `InvalidInput`, `Refused` and `NotFound`.
- The benchmark of allocating and grading a large course.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
