<!-- phil-dev source-sha256=255329661a22beb2007cd668ce7d3576c5fb15e81f5325a4b50471d266de77a7 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau : les services sur le magasin en mémoire, le
magasin Doctrine sur SQLite en mémoire, la commande, et le conteneur construit depuis la configuration. Les deux
magasins passent le même contrat. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente y sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

Dans les tests d'une application, `store: memory` garde les signets en mémoire, sans tables.

## Le banc d'essai

`tests/Benchmark/BookmarksBundleBench.php` mesure, sur le magasin Doctrine sur SQLite en mémoire avec 10 000 signets de
100 membres, les signets d'un membre parmi les 50 cibles d'une page de deux types, et la première page de 50 signets du
membre.

```sh
composer bench -- --group=bookmarks-bundle
```
