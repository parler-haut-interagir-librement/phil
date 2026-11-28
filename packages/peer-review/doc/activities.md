# Activities

An `Activity` holds an identifier, a `Schedule`, a rubric and an `ActivityPolicy`. Every call of `PeerReview` takes the
activity and reads its phase on the clock.

## Phases

| Phase | What happens | Dated |
|---|---|---|
| `NotStarted` | Nothing yet. | Before the first window |
| `Submission` | Authors hand in their work, and hand it in again. | Always |
| `Calibration` | Reviewers attempt the pre-graded examples; reviewers are allocated. | When the policy calibrates |
| `Assessment` | Reviewers assess the works allocated to them, and their own when asked; teachers assess; reviewers are allocated. | Always |
| `Grading` | Teachers assess what needs it; authors read their feedback. | Optional |
| `Closed` | Authors read their feedback; nothing changes. | After the last window |

A `PhaseWindow` runs from its start, included, to its end, excluded; instants are kept in UTC. A `Schedule` takes the
windows in their order, each phase once, each starting when the one before ends, so that an instant always falls in
exactly one phase. A schedule always dates submission and assessment. An activity dates a calibration phase exactly
when its policy has a `CalibrationPolicy`.

## Rubric

The rubric is a list of 1 to 50 `Criterion` of `phil/proposal-review`, with distinct identifiers, each on its own scale
and with its weight. Every assessment — a peer's, an author's on their own work, a teacher's — and every calibration
example fills it: each criterion once, within its scale, and nothing else. `Activity::check()` refuses anything else
with `InvalidInput`; `Activity::score()` gives the weighted score of a filled rubric, from 0 to 1, each criterion first
brought to 0–1 on its own scale.

## Policy

| Setting | Default | Meaning |
|---|---|---|
| `reviewsPerSubmission` | 3 | The peers who assess each work, and the works each reviewer assesses; 1 to 20. |
| `selfAssessment` | false | Whether each author also assesses their own work. |
| `aggregation` | `Median` | How the peers' scores make the grade of a work, and the peers' reference of a review. |
| `teacherPrevails` | true | Whether a teacher's assessment replaces the peers' in the grade of the work and in the reference of its reviews. |
| `strictness` | `Fair` | How fast the quality of a review falls away from its reference. |
| `minimumComparisons` | 2 | The other assessments of the same work needed to grade a review against the peers; 1 to 20. |
| `workWeight` | 80 | The share of the work in the final grade, in percent; the reviews have the rest. |
| `revealReviewers` | false | Whether authors see which peer wrote each assessment. |
| `calibration` | null | The `CalibrationPolicy`, when the schedule dates its phase. |

## Submission

`submit()` hands in a work during the submission phase, named by its identifier, its author and an optional reference
to where the application keeps it (1 to 2,048 bytes without control characters). Handing it in again under the same
identifier replaces it. An author hands in one work: a second identifier for the same author, or an identifier that
belongs to another author, is refused. An author is a person or a team, named by a stable identifier.

## Allocation

`allocate()` draws the reviewers once, during the calibration or the assessment phase, from the works handed in. The
authors are shuffled into a circle and each one reviews the works of the authors who follow them: every work gets
exactly `reviewsPerSubmission` reviewers and every author reviews exactly as many works, never their own. The shuffle
draws from the seed — 1 to 255 bytes — so that the same seed and the same works give the same allocation, whatever
order the store lists them in: publishing the seed afterwards lets anyone check that it was not arranged. Keep the
seed secret until the allocation is made.

A `Conflict` declares a reviewer who must not assess an author's work: teammates, relatives. A shuffle that breaks a
conflict is followed by another, at most 64 times; past that, the allocation is refused and the conflicting works are
allocated by hand. The allocation needs one work more than the reviews asked, and spreads at most 10,000 works.

`allocateTo()` gives one work to one reviewer by hand during the same phases — a late author, a replacement, a reviewer
from outside the class — but never to its author. `allocationsOf()` lists the works allocated to a reviewer.

## Calibration

A `CalibrationPolicy` holds 1 to 20 `Example`s: works the teachers have assessed, whose scores are the reference. During
the calibration phase, `attemptCalibration()` scores an example: the attempt keeps its distance from the reference, from
0 to 1, and whether it agrees, that is whether the distance is at most the tolerance (0.15 by default). A reviewer
attempts each example until they agree or until `maxAttempts` (3 by default, at most 10) run out; a settled example is
not attempted again.

`calibrationStatus()` tells the examples agreed, exhausted and still open. `revealedReference()` gives the reference of
an example only once it is settled for the reviewer, so that it cannot be copied on the first attempt. When the
calibration is `required` (the default), a reviewer assesses a peer only once every example is settled; running out of
attempts settles an example too, so that nobody is stuck, and the grades say who agreed on all of them.

## Assessment

`assess()` records an assessment during the assessment phase: a work allocated to the reviewer, or the reviewer's own
work when the policy asks for self-assessment. `assessAsTeacher()` records a teacher's assessment during the assessment
or the grading phase; a teacher is anyone the application lets call it, but never the author of the work. Each
assessment fills the rubric and may carry a comment of UTF-8 text, at most 20,000 bytes. Assessing a work again replaces
the earlier assessment of the same reviewer.

## Feedback

`feedbackFor()` gives an author the assessments of their work from the grading phase on: the teachers' first, then the
peers', then their own, each kind in the order it was submitted. A peer's identifier is left out unless the policy
reveals reviewers; a teacher's and the author's own are kept.

## Events

With an event dispatcher, `PeerReview` tells `SubmissionReceived`, `ReviewersAllocated` (the reviewers who received work,
once each, and the count), `CalibrationAttempted` and `AssessmentSubmitted`. Events carry identifiers only: never scores,
comments or references.
