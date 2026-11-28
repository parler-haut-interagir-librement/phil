# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PeerReview` | The service: submission, allocation, calibration, assessment, feedback and grades, each in its phase. |
| `Activity` | An activity: its identifier, schedule, rubric and policy; checks and scores a filled rubric. |
| `ActivityPolicy` | How an activity reviews and grades. |
| `Schedule` | The dated phases of an activity, without a gap. |
| `PhaseWindow` | One dated phase, start included, end excluded. |
| `Phase` | The phases, in their order. |
| `Strictness` | How fast the quality of a review falls with its distance from the reference. |
| `Submission` | A work handed in by one author. |
| `Allocation` | A work given to a reviewer. |
| `Allocator` | The seeded, balanced random allocation that avoids conflicts. |
| `Conflict` | A reviewer who must not assess an author's work. |
| `Assessment` | A filled rubric and its comment, by one reviewer on one work. |
| `AssessmentKind` | Peer, self or teacher. |
| `Feedback` | An assessment as its author reads it. |
| `Calibration\CalibrationPolicy` | The examples, the tolerance, the attempts, and whether calibration is required. |
| `Calibration\Example` | A pre-graded work and its reference scores. |
| `Calibration\CalibrationAttempt` | One attempt on an example, its distance and whether it agreed. |
| `Calibration\CalibrationStatus` | The examples agreed, exhausted and open for a reviewer. |
| `Grading\Grader` | The double grade, apart from any store. |
| `Grading\Grades` | The grades of an activity, by work and by participant. |
| `Grading\WorkGrade` | The grade of a work and its basis. |
| `Grading\ReviewQuality` | The quality of one review, its reference and its distance. |
| `Grading\ParticipantGrade` | The work, reviews and final grades of a participant. |
| `Grading\Basis` | What a grade rests on: teacher, peers, or too few. |
| `Grading\Distance` | The distance between scores and a reference, from 0 to 1. |
| `Contract\PeerReviewStore` | Where an activity's records are kept. |
| `Memory\InMemoryPeerReviewStore` | The store in memory. |
| `Event\SubmissionReceived` | A work was handed in. |
| `Event\ReviewersAllocated` | Reviewers were allocated. |
| `Event\CalibrationAttempted` | An example was attempted. |
| `Event\AssessmentSubmitted` | An assessment was recorded. |
| `Exception\PeerReviewException` | Every exception of the package. |
| `Exception\InvalidInput` | A value never accepted. |
| `Exception\Refused` | A valid request refused in the current phase or state. |
| `Exception\NotFound` | A submission or an example the activity does not have. |
