<!-- phil-dev source-sha256=b41bdfe0a7116528565c9ba7143a7a888fcbbe39af9385f48ab730b568361ed6 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## Les cibles de fuzzing

`tests/Fuzz/csv-reader.php` et `tests/Fuzz/case-reader.php` donnent aux deux lecteurs des fichiers que personne n'a
écrits, à partir des germes de `tests/Fuzz/corpus/<cible>` : quoi qu'ils lisent, ils donnent un référentiel ou refusent
avec `InvalidImport`, ne lancent jamais autre chose ni n'émettent d'avertissement, et un référentiel qu'ils donnent
s'évalue sans rien lancer. Dans le monodépôt, `composer fuzz` les exécute.

## Le banc d'essai

`tests/Benchmark/ProficiencyBench.php` mesure les deux chemins critiques : l'état de chaque compétence d'un référentiel
de 5 460 compétences, sur six niveaux de profondeur, pour une personne qui détient 2 048 évaluations, et la lecture d'un
paquet CASE de 1 364 éléments. Dans le monodépôt, `composer bench` l'exécute.
