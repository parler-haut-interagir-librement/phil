# Bank and attempts

## The versioned bank

A `QuestionRepository` keeps the versions of the questions and of the stimuli; a version once added never changes, and a
storage refuses a second one with the same identifier and number. `QuestionBank` adds to it:

- `save()` keeps a new question as its version 1, and a corrected question as the next version of the same identifier.
  A question of another type is another question: it is refused. A question that does not differ from the latest
  version adds nothing, so that importing the same file twice changes nothing.
- `saveStimulus()` does the same for a stimulus.
- `exists()` says whether a question is there, whatever its version.

`InMemoryQuestionRepository` keeps the versions in memory, for the tests and for a bank read from a document.

## Assessments

An `Assessment` holds 1 to 500 questions, each an `AssessmentItem` with its points — more than 0, at most 10,000 —, a
`Behaviour`, a time limit from a minute to a day or none, 1 to 100 attempts per person or no limit, and a pass mark from
0 to its highest mark. An assessment names its questions by identifier: an attempt takes the latest version of each when
it starts.

## Attempts

`Attempt::start()` takes the latest version of each question and of its stimulus, and keeps them with the points, the
behaviour, the pass mark, the tries and the deadline: correcting the bank or the assessment afterwards never changes an
attempt. A question or a stimulus missing from the bank throws an `UnknownQuestion`.

`record()` records an answer to the question at a position, counted from 0: in deferred mode it replaces the one
recorded, in interactive mode it is the next try. It refuses with an `AttemptRefused` whose `reason` says why:

| Reason | When |
|---|---|
| `attempt.ended` | the attempt ended |
| `attempt.expired` | the deadline passed, beyond the grace |
| `attempt.no_tries_left` | the tries are used, or a try got all the points |
| `attempt.unknown_item` | no question at the position, or not the version the attempt showed |
| `attempt.certainty_required`, `attempt.certainty_not_used` | the certainty is missing in certainty-based marking, or given elsewhere |

`triesLeft()` says the tries left for a question. An attempt is immutable: each operation returns the attempt changed.

### The deadline

The deadline is the server's: the start plus the time limit plus the person's extra time. `record()` and `end()` take
the instant of the server and a grace in seconds, for the answers sent by the network as the time runs out.
`secondsLeft()` gives what a screen counts down; `isPastDeadline()` says whether the deadline has passed.

### Accommodations

An `Accommodation` gives one person extra seconds, up to a day, and extra tries per question in interactive mode, up to
ten. It is passed to `start()`; the attempt keeps its effect.

### The end and its reason

`end()` ends the attempt with an `EndReason`, kept with it:

| Reason | Means |
|---|---|
| `EndReason::Submitted` | the person sent it |
| `EndReason::TimeExpired` | its time ran out; the answers recorded before the deadline are marked |
| `EndReason::AdaptiveStop` | an adaptive engine stopped it, its measure precise enough |

An attempt past its deadline ends at it, as run out of time, whatever reason is given; `expireIfDue()` ends it so when
its deadline passed, and returns it unchanged otherwise.

### Marking by hand

Once the attempt ended, `mark()` gives the answer to an essay its `ManualMark`: from 0 to the question's points, with
who gave it, their comment and when. The grader counts it; until then the attempt waits for a person.
