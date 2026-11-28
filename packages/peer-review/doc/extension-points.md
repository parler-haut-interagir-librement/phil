# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep submissions, allocations, assessments and attempts in your storage | Implement `Contract\PeerReviewStore` and pass it to `PeerReview` |
| React to what participants do — notify a reviewer, award a badge, log | Pass a PSR-14 event dispatcher and listen to the events of `Event\` |
| Read the phases on another time | Pass any PSR-20 clock |
| Grade from your own data, or offline | Call `Grading\Grader::grade()` with the submissions, allocations, assessments and calibration statuses |
| Allocate without the service | Call `Allocator::allocate()`, then save the allocations yourself |

## The store

`PeerReviewStore` scopes every read to one activity. An implementation:

- replaces a submission by its identifier, an assessment by its submission and reviewer, and keeps an allocation once
  per submission and reviewer;
- lists submissions by identifier, allocations and assessments by submission then reviewer, and attempts in the order
  they were made;
- keeps nothing between requests but what it stores, so that `PeerReview` stays safe in a long-running worker.

`Memory\InMemoryPeerReviewStore` is the reference implementation, for tests and one-process use.

## The events

| Event | When | Carries |
|---|---|---|
| `SubmissionReceived` | A work is handed in, or again | Activity, submission, author |
| `ReviewersAllocated` | Reviewers are allocated, at random or by hand | Activity, the reviewers once each, the count |
| `CalibrationAttempted` | An example is attempted | Activity, example, reviewer, whether it agreed |
| `AssessmentSubmitted` | An assessment is recorded, or replaced | Activity, submission, reviewer, kind |

Events carry identifiers only; a listener that needs more reads the store. They are plain objects, ready for an
asynchronous transport.

## Exceptions

Every exception implements `Exception\PeerReviewException`: `InvalidInput` for a value never accepted, `Refused` for a
valid request the activity refuses now, `NotFound` for a submission or an example the activity does not have.
