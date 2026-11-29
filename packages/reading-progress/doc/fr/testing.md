<!-- phil-dev source-sha256=a9dc03e7c53a9f1ebec4408c9a7621cd56d8716cd60750a014b71cebed0950c7 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
borne à sa limite et un pas au-delà, les identifiants acceptés et refusés, un texte qui n'est pas en UTF-8, le
pourcentage lu au début, dans un bloc sans texte, à la fin et au-delà du texte d'un bloc, les caractères et les minutes
restants arrondis vers le haut, la citation qu'une position prend dans le document, chaque manière de retrouver une
position (exacte, déplacée avant ou après, en cas d'égalité, dans un autre bloc, bornée, perdue), les événements de
début et d'achèvement et leur ordre, un pourcentage d'achèvement inférieur à 100, une position en retard d'un second
appareil, la reprise, et la progression stockée relue et chaque sorte de texte abîmé refusée. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## La cible de fuzzing

`tests/Fuzz/progress.php` donne à `Progress::fromString()` des textes stockés que personne n'a écrits : chacun donne une
progression dans ses bornes ou l'exception propre à la bibliothèque, son texte stocké se relit en le même texte, et la
reprendre dans un petit document donne une position que ce document contient, ou une position perdue. Dans le
monodépôt, `composer fuzz` l'exécute à partir des germes de `tests/Fuzz/corpus/reading-progress-stored`.

## Le banc d'essai

`tests/Benchmark/ReadingProgressBench.php` construit un livre de 5 000 paragraphes et mesure le document construit à
partir de ses blocs, une position enregistrée et sa progression stockée de nouveau, et la dernière position retrouvée
une fois son paragraphe disparu, ce qui parcourt tous les blocs. Dans le monodépôt, `composer bench` l'exécute.
