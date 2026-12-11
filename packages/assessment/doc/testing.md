# Testing

## The package's tests

The tests are PHPUnit tests in `tests/Unit`, run from the root of the monorepo with `composer test`, or on their own:

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

They run without a kernel, a database or a network. `tests/Fixtures/Samples` builds one question of each type, a
stimulus and assessments; `tests/Fixtures/Bank` a bank that holds them. In the monorepo, Infection holds the package at
100 % of covered mutants.

## Testing an application's attempts

An attempt is tested with the bank in memory and an instant of the test's choosing:

```php
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Grading\Grader;

$repository = new InMemoryQuestionRepository();
$repository->add($question);
$attempt = Attempt::start('a1', $assessment, $repository, 'person', null, new DateTimeImmutable('2026-01-01 10:00 UTC'));
$result = new Grader($repository)->grade($attempt);
```

## The fuzz targets

`tests/Fuzz/assessment-document.php` reads documents nobody wrote with `AssessmentDocument::fromJson()`, checks that a
document read back writes the same, then has each question read and mark answers taken from the same text and show
itself: each step returns or throws an `AssessmentException`. Its seeds are in `tests/Fuzz/corpus/assessment-document`.

`tests/Fuzz/assessment-question-csv.php` reads CSV files of questions nobody wrote within small bounds and plans them
with `QuestionImportProfile`: reading and planning return or throw an `ImportWizardException`, each row is either
planned or refused, and a row the dry run accepts reads as the question of its identifier, which writes and reads back
the same. Its seeds are in `tests/Fuzz/corpus/assessment-question-csv`.

```sh
composer fuzz -- assessment-document
composer fuzz -- assessment-question-csv
```

## The benchmark

`tests/Benchmark/GradeBench.php` measures the hot paths on an assessment of 500 questions: marking an attempt, reading
it back from its storage, reading the bank's document, and the statistics of 200 marked attempts.

```sh
composer bench
```
