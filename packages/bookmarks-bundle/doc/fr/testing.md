<!-- phil-dev source-sha256=6ef45872bc5f0d7f3ad953e6998d8359444fa36da1889a06c946c4adfcb47858 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau : les services sur le magasin en mémoire, le
magasin Doctrine sur SQLite en mémoire, la commande, et le conteneur construit depuis la configuration. Les deux
magasins passent le même contrat. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Dans les tests d'une application, `store: memory` garde les signets en mémoire, sans tables.

## Le banc d'essai

`tests/Benchmark/BookmarksBundleBench.php` mesure, sur le magasin Doctrine sur SQLite en mémoire avec 10 000 signets de
100 membres, les signets d'un membre parmi les 50 cibles d'une page de deux types, et la première page de 50 signets du
membre.

```sh
composer bench -- --group=bookmarks-bundle
```
