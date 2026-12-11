# Exchange format

## `phil-assessment/1`

`AssessmentDocument` writes and reads stimuli, questions and assessments as one JSON document. A document read back
writes the same text.

```json
{
    "format": "phil-assessment/1",
    "stimuli": [
        {"id": "passage", "version": 1, "title": "The solar system", "text": "The planets go round the Sun."}
    ],
    "questions": [
        {"id": "capital", "version": 1, "type": "single_choice", "stem": "Which city is the capital of France?",
         "feedback": "Paris has been the capital since 987.", "tags": ["geography"],
         "choices": [{"id": "paris", "text": "Paris"}, {"id": "lyon", "text": "Lyon"}], "correct": ["paris"],
         "partial_credit": "all_or_nothing"},
        {"id": "order", "version": 1, "type": "ordering", "stem": "Put the planets in order.", "stimulus": "passage",
         "items": [{"id": "mercury", "text": "Mercury"}, {"id": "venus", "text": "Venus"}], "partial_credit": "per_part"}
    ],
    "assessments": [
        {"id": "quiz", "title": "General knowledge", "items": [{"question": "capital", "points": "2"}],
         "behaviour": {"mode": "interactive", "max_tries": 3, "penalty": "0.25"},
         "time_limit": 600, "max_attempts": 3, "pass_mark": "1"}
    ]
}
```

Decimals are strings, such as `"1.5"`. The fields left out take their defaults: version 1, no feedback, no stimulus, no
tag, the type's first partial credit, a tolerance of 0, a short answer of 200 characters and an essay of 10,000, three
tries without penalty, no time limit, no limit of attempts, no pass mark.

## The fields of each type

| Type | Fields |
|---|---|
| `single_choice`, `multiple_choice` | `choices` (`id`, `text`), `correct` (identifiers), `partial_credit`, `draw` (a single choice: how many choices an attempt shows) |
| `true_false` | `correct` (`true` or `false`) |
| `short_answer` | `patterns` (`pattern`, `percent`), `case_sensitive`, `max_length`, `partial_credit` |
| `numeric` | `expected`, `tolerance`, `unit` (a symbol of `Unit`), `equivalent_units` (`true` to convert an answer in another unit of the same dimension) |
| `matching` | `premises`, `targets` (`id`, `text`), `pairs` (the target of each premise), `partial_credit` |
| `ordering` | `items` (`id`, `text`) in the right order, `partial_credit` (`all_or_nothing`, `per_part` or `transitions`) |
| `cloze` | `text` with `[[id]]` gaps, `gaps` (`accepted`, `case_sensitive`) by identifier, `partial_credit` |
| `essay` | `max_length`, `guidance` |

An assessment's `behaviour` is `{"mode": "deferred", "certainty": false}` or
`{"mode": "interactive", "max_tries": 3, "penalty": "0"}`.

## Bounds

Reading is bounded before anything is built: 4 MiB, a depth of 32, 5,000 stimuli, 5,000 questions and 200 assessments.
Every field is checked; a field missing, of the wrong shape or breaking a rule throws an `InvalidDocument` whose message
names its path — `document.questions[3].correct` —, never its value.

`QuestionFormat` and `AssessmentFormat` read and write one question, one stimulus, one assessment or one accommodation,
for a storage that keeps them one by one.

## The stored attempt

`AttemptFormat` writes an attempt as the fields a storage keeps, under the format `phil-assessment-attempt/1`, its
instants in UTC to the second: the versions it showed, the behaviour, the tries allowed, the deadline, each try with its
answer, its certainty and its instant, the marks given by hand, the end and its reason. It reads them back the same, and
throws an `InvalidDocument` on a stored attempt it cannot read.
