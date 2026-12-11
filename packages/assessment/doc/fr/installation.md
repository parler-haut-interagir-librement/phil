<!-- phil-dev source-sha256=e2585fb6fa9169c19b6e949fa901b85fca571e84ca40b3fd47b84ce9de79dc7b -->
# Installation

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`. L'import CSV lit ses fichiers avec phil/import-wizard, que
Composer installe avec la bibliothèque.

## Installer

```sh
composer require phil/assessment
```

La bibliothèque n'a ni configuration ni service : une application construit ses objets, ou utilise
phil/assessment-bundle, qui stocke la banque et les tentatives avec Doctrine et montre les tentatives dans Twig.

## Une première tentative

Un document du format d'échange contient les questions et l'évaluation. La banque garde les questions comme leur
première version ; la tentative démarre sur la dernière version de chacune, enregistre les réponses, prend fin et est
notée.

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

Une application garde la banque et les tentatives dans son propre stockage : elle implémente `QuestionRepository` et
stocke une tentative comme l'écrit `AttemptFormat::toArray()` — voir [Points d'extension](extension-points.md).
