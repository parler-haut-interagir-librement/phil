<!-- phil-dev source-sha256=918cbf0e6459d9dd85c3a9314263d8d195607bb0b7fd8ad6c1c761e4d9ed7897 -->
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

Dans les tests d'une application, `store: memory` garde les séries en mémoire, sans tables.

## Le banc d'essai

`tests/Benchmark/SeriesBundleBench.php` mesure, sur le magasin Doctrine sur SQLite en mémoire, une série au
compte-gouttes de 1 000 entrées en 10 saisons, dont un membre a lu 500 : sa table des matières, l'entrée précédente et
la suivante de l'une d'elles, et la progression du membre.

```sh
composer bench -- --group=series-bundle
```
