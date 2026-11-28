# Grading

`PeerReview::grades()` reads the store and gives `Grades`: a `WorkGrade` per submission and a `ParticipantGrade` per
author and per reviewer, each part from 0 to 1 and each with what it rests on. `Grader` does the arithmetic apart from
any store, for an application that grades from its own data. Teachers read the grades at any phase and decide when the
participants see them.

## The grade of a work

| Basis | When | Score |
|---|---|---|
| `Teacher` | `teacherPrevails` and a teacher assessed the work | The teachers' scores, aggregated |
| `Peers` | Otherwise, with at least one assessment counted | The peers' scores, aggregated by the policy; teachers count as peers when they do not prevail |
| `TooFew` | Nobody assessed the work | null |

The score of each assessment is the weighted score of its rubric. An author's assessment of their own work never counts
in the grade of the work. `WorkGrade::$assessments` is the number of assessments counted.

## The quality of a review

Each peer and self assessment is compared with a reference, criterion by criterion, each brought to 0–1 on its own
scale:

| Basis | Reference |
|---|---|
| `Teacher` | The teachers' assessment of the same work, when it prevails |
| `Peers` | The other assessments of the same work — peers, and teachers when they do not prevail —, aggregated criterion by criterion, when there are at least `minimumComparisons` of them |
| `TooFew` | No reference: the review is not graded, rather than graded on too little |

The distance is the weighted mean, over the criteria, of the gap between the review and the reference: 0 for the same
scores, 1 for opposite ends of every scale. The strictness turns it into the quality, `1 - factor × distance`, never
below 0:

| Strictness | Factor | The quality reaches 0 at a distance of |
|---|---|---|
| `Lax` | 1 | 1 |
| `Fair` | 2 | 0.5 |
| `Strict` | 3 | a third |

`ReviewQuality` keeps the reference, the distance and the quality, so that a reviewer is told why, not only how much.
Teachers' assessments are references and receive no quality.

## The final grade

| Part | Value |
|---|---|
| `work` | The grade of the participant's submission; null without one, or when nobody assessed it |
| `reviews` | The mean quality of their graded reviews; null without any |
| `final` | `workWeight` % of the work and the rest of the reviews; when one weight is 100 %, that part alone; null while a part that weighs in it is missing |
| `missingReviews` | The works allocated to them that they did not assess |
| `calibrated` | Whether they agreed on every calibration example; null without a calibration |

A participant who reviewed nothing has no `reviews` and so no `final` grade under a shared weight: the teacher decides,
with `missingReviews` in hand, rather than the library counting a zero.
