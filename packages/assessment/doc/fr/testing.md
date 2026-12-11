<!-- phil-dev source-sha256=876fb3e8d4f40e4c82743010cd9918c7719a7306ac83bfca4e313779446a4610 -->
# Tests

## Les tests du paquet

Les tests sont des tests PHPUnit sous `tests/Unit`, lancés depuis la racine du monodépôt avec `composer test`, ou seuls :

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Ils s'exécutent sans noyau, sans base de données et sans réseau. `tests/Fixtures/Samples` construit une question de
chaque type, un stimulus et des évaluations ; `tests/Fixtures/Bank` une banque qui les contient. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## Tester les tentatives d'une application

Une tentative se teste avec la banque en mémoire et un instant choisi par le test :

```php
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Grading\Grader;

$repository = new InMemoryQuestionRepository();
$repository->add($question);
$attempt = Attempt::start('a1', $assessment, $repository, 'person', null, new DateTimeImmutable('2026-01-01 10:00 UTC'));
$result = new Grader($repository)->grade($attempt);
```

## Les cibles de fuzzing

`tests/Fuzz/assessment-document.php` lit des documents que personne n'a écrits avec `AssessmentDocument::fromJson()`,
vérifie qu'un document relu s'écrit de la même façon, puis fait lire et noter à chaque question des réponses tirées du
même texte, et la fait se montrer : chaque étape renvoie ou lance une `AssessmentException`. Ses graines sont dans
`tests/Fuzz/corpus/assessment-document`.

`tests/Fuzz/assessment-question-csv.php` lit des fichiers CSV de questions que personne n'a écrits, dans de petites
bornes, et les planifie avec `QuestionImportProfile` : la lecture et la planification renvoient ou lancent une `ImportWizardException`,
chaque ligne est soit planifiée, soit refusée, et une ligne que la simulation accepte se lit comme la question de son
identifiant, qui s'écrit et se relit à l'identique. Ses graines sont dans
`tests/Fuzz/corpus/assessment-question-csv`.

```sh
composer fuzz -- assessment-document
composer fuzz -- assessment-question-csv
```

## Le banc d'essai

`tests/Benchmark/GradeBench.php` mesure les chemins chauds sur une évaluation de 500 questions : noter une tentative, la
relire depuis son stockage, lire le document de la banque, et les statistiques de 200 tentatives notées.

```sh
composer bench
```
