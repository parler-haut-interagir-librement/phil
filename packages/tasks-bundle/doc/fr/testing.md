<!-- phil-dev source-sha256=9af0c7216eb8ffee890fe04c1c51ec7b086c917e76d826b8a6bbf175c106049a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : les services sur le magasin
en mémoire, le magasin DBAL sur SQLite en mémoire, les tables et le conteneur construit depuis la configuration. Les
deux magasins passent le même contrat, `RepositoryContract`. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

Dans les tests d'une application, `store: memory` garde les tableaux et les tâches en mémoire, sans tables, et les vide
entre deux requêtes.

## Le banc d'essai

`tests/Benchmark/TasksBundleBench.php` mesure, sur le magasin DBAL sur SQLite en mémoire, un tableau de 500 tâches en
quatre colonnes lu en entier, les tâches ouvertes d'un membre à qui 50 d'entre elles sont confiées, et une tâche
déplacée en haut d'une autre colonne, qui renumérote les deux colonnes.

```sh
composer bench -- --group=tasks-bundle
```
