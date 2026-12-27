<!-- phil-dev source-sha256=8aafd5f5b70bd171e2de391ecfd235ae514a1fa3420f5cd715f6b622bb70029e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau : l'édition des séries et la lecture sont
rejouées sur le magasin en mémoire, sur un magasin qui garde des copies, et sur le magasin Doctrine sur SQLite en
mémoire, chaque vérification relisant les tables ; les magasins passent un même contrat ; le conteneur est construit
depuis la configuration et compilé. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente y sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

Dans les tests d'une application, `store: memory` garde les séries en mémoire, sans tables.

## Le banc d'essai

`tests/Benchmark/SeriesBundleBench.php` mesure, sur le magasin Doctrine sur SQLite en mémoire, une série au
compte-gouttes de 1 000 entrées en 10 saisons, dont un membre a lu 500 : sa table des matières, l'entrée précédente et
la suivante de l'une d'elles, et la progression du membre.

```sh
composer bench -- --group=series-bundle
```
