# phil/assessment

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/assessment/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/assessment)

**Run quizzes and exams: question types, interactive or deferred feedback, certainty-based marking, a versioned
question bank and per-person accommodations.**

phil/assessment is a plain PHP library. It holds the **questions** of nine types — one choice or several, true or
false, a short answer compared to accepted patterns, a number within a tolerance, matching, ordering, a text with gaps,
and an essay marked by hand —, the **stimulus** several questions share, and the **assessments** built on them, with
their behaviour, time limit, attempts and pass mark.

A question is marked the same way every time, and **explained** step by step: a share of its points that each type
declares — all or nothing, per part, right minus wrong —, never a float, every product rounded once to the millionth.
An assessment marks **deferred**, every answer at the end, with **certainty-based marking** if asked, or
**interactive**, each answer checked when sent, a wrong one tried again at a penalty.

The **bank is versioned**: a corrected question becomes the next version of the same one, and an **attempt** keeps the
versions it showed, its behaviour and its deadline with the person's **accommodation** — extra time, extra tries. It
records the answers until it ends and keeps why it ended: sent, out of time, or stopped by an adaptive engine. The
screen gets what a question shows, **never its expected answers** before the answer is final. The **facility and the
discrimination** of each question are read from the marked attempts.

The questions, stimuli and assessments travel in the JSON format `phil-assessment/1`, read within bounds and written
back the same. The questions also come from a **CSV file** through phil/import-wizard, with a dry run that refuses each
row the bank would refuse, cell by cell, and a file of the refused rows to correct. QTI 3.0 serves as the checklist of
the vocabulary, not as the format: an adapter can read and write it on top of the library.

## Status

| Part | State |
|---|---|
| The nine question types, partial credit declared per type, explained marks | Implemented and tested |
| Orderings marked by transitions, numeric answers in equivalent units | Implemented and tested |
| `Decimal` and `Fraction`: exact points, tolerances, penalties and shares | Implemented and tested |
| The versioned bank, the shared stimuli | Implemented and tested |
| Assessments, behaviours, certainty-based marking, accommodations | Implemented and tested |
| Attempts: the server's deadline, tries, end reasons, marks given by hand | Implemented and tested |
| `Grader`, `ItemStatistics`, `DistractorAnalysis`: marks, facility, discrimination and the options each group chose | Implemented and tested |
| `MarkerAgreement`: the exact agreement of two markers on the same copies | Implemented and tested |
| The format `phil-assessment/1` and the stored attempt | Implemented and tested |
| The CSV import of the questions through phil/import-wizard | Implemented and tested |
| A QTI 3.0 adapter, adaptive selection, random variants of a calculated question | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and a first attempt from start to end. |
| [Questions](doc/questions.md) | The nine types, their answers, their partial credit, the stimuli and what a screen shows. |
| [Marking](doc/marking.md) | Decimals and shares, the explanation, the behaviours, certainty-based marking, statistics. |
| [Bank and attempts](doc/bank-and-attempts.md) | The versions, the attempts, the deadline, the accommodations, the end reasons, marking by hand. |
| [Exchange format](doc/exchange-format.md) | The JSON format `phil-assessment/1`, its bounds, and the stored attempt. |
| [CSV import](doc/csv-import.md) | The CSV file of questions, its cells, the dry run and the refused rows. |
| [Extension points](doc/extension-points.md) | The repository, the interactions, and what is stable. |
| [Testing](doc/testing.md) | The tests, the fuzz targets and the benchmark. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/assessment
```

```php
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Grading\Grader;

$document = AssessmentDocument::fromJson($json);
$repository = new InMemoryQuestionRepository();
$bank = new QuestionBank($repository);

foreach ($document->questions as $question) {
    $bank->save($question);
}

$assessment = $document->assessments[0];
$attempt = Attempt::start($attemptId, $assessment, $repository, $personId, null, $now);
$question = $repository->find($attempt->items[0]->question, $attempt->items[0]->version);
$attempt = $attempt->record(0, $question, $question->interaction->answer($_POST['answer']), $now);
$result = new Grader($repository)->grade($attempt->end(EndReason::Submitted, $now));
```

## Requirements

PHP 8.5 or later, with `ext-mbstring`, and phil/import-wizard for the CSV import.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
