# Extension points

The library is in its `0.x` releases: the ports, the value objects and the exceptions may change in a minor release,
said in the changelog. They are meant to be stable from `1.0`.

| Port | Implemented by | Does |
|---|---|---|
| `Bank\QuestionRepository` | `InMemoryQuestionRepository`, or the application's storage | keeps the versions of the questions and of the stimuli |
| `Interaction\Interaction` | the nine interactions, or an application's own | reads, marks and shows one kind of question |
| `ImportWizard\Contract\ImportTarget` | `Import\QuestionImportTarget` | writes the rows of the CSV file to the bank |

## The repository

A storage implements `QuestionRepository`: the latest version of a question and of a stimulus, a version by its number,
and the addition of a version. It refuses a version that exists — a unique key on the identifier and the number does
it —, so that two corrections saved at once never overwrite each other. A storage that keeps one question per row
writes `QuestionFormat::toArray()` and reads it back with `QuestionFormat::fromArray()`.

```php
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Question\Question;

final readonly class SqlQuestionRepository implements QuestionRepository
{
    public function add(Question $question): void
    {
        $this->insert('questions', ['id' => $question->id, 'version' => $question->version, 'definition' => json_encode(QuestionFormat::toArray($question), \JSON_THROW_ON_ERROR)]);
    }

    // latest(), find(), latestStimulus(), findStimulus(), addStimulus()…
}
```

## The attempts

The library keeps no attempt: an application stores what `AttemptFormat::toArray()` writes and reads it back with
`AttemptFormat::fromArray()`, with the columns it searches by — the assessment, the person, the deadline, the end. An
attempt is immutable; two requests that change the same attempt at once are told apart by the storage, with a revision
compared on each write.

## An interaction of one's own

A type of question beyond the nine implements `Interaction`. The exchange format reads only the nine; an application's
own interaction travels in its own format, or through an adapter. An interaction keeps to the promises of the others:
`answer()` throws `InvalidAnswer` with a short code, `score()` is deterministic and explained by its steps,
`presentation()` never holds the expected answers.

## A QTI adapter

QTI 3.0 is the checklist of the vocabulary. An adapter that reads or writes QTI maps its items to the nine
interactions and its tests to assessments, and lives in a package of its own, named for what it adapts.
