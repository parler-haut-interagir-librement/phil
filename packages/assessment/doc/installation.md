# Installation

## Requirements

PHP 8.5 or later, with `ext-mbstring`. The CSV import reads its files with phil/import-wizard, which Composer installs
with the library.

## Installing

```sh
composer require phil/assessment
```

The library has no configuration and no service: an application builds its objects, or uses phil/assessment-bundle,
which stores the bank and the attempts with Doctrine and shows the attempts in Twig.

## A first attempt

A document of the exchange format holds the questions and the assessment. The bank keeps the questions as their first
version; the attempt starts on the latest version of each, records the answers, ends, and is marked.

```php
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Bank\QuestionBank;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Format\AssessmentDocument;
use Phil\Assessment\Grading\Grader;

$document = AssessmentDocument::fromJson(<<<'JSON'
    {
        "format": "phil-assessment/1",
        "questions": [
            {"id": "capital", "type": "single_choice", "stem": "Which city is the capital of France?",
             "choices": [{"id": "paris", "text": "Paris"}, {"id": "lyon", "text": "Lyon"}], "correct": ["paris"]},
            {"id": "pi", "type": "numeric", "stem": "Give pi to two decimals.", "expected": "3.14", "tolerance": "0.01"}
        ],
        "assessments": [
            {"id": "quiz", "title": "Warm-up", "items": [{"question": "capital", "points": "1"}, {"question": "pi", "points": "2"}],
             "behaviour": {"mode": "deferred"}, "time_limit": 600, "pass_mark": "2"}
        ]
    }
    JSON);

$repository = new InMemoryQuestionRepository();
$bank = new QuestionBank($repository);

foreach ($document->questions as $question) {
    $bank->save($question);
}

$attempt = Attempt::start('attempt-1', $document->assessments[0], $repository, 'person-42', null, $now);

foreach ($attempt->items as $position => $item) {
    $question = $repository->find($item->question, $item->version);

    try {
        $attempt = $attempt->record($position, $question, $question->interaction->answer($input[$position] ?? null), $now);
    } catch (InvalidAnswer $invalidAnswer) {
        // Show $invalidAnswer->reason beside the question, such as "answer.not_a_number".
    } catch (AttemptRefused $attemptRefused) {
        // The attempt ended, its deadline passed, or the tries are used: $attemptRefused->reason says which.
    }
}

$result = new Grader($repository)->grade($attempt->end(EndReason::Submitted, $now));

echo $result->total->toString(), ' / ', $result->maximum->toString();
```

An application keeps the bank and the attempts in its own storage: it implements `QuestionRepository` and stores an
attempt as `AttemptFormat::toArray()` writes it — see [Extension points](extension-points.md).
