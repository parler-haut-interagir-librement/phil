<!-- phil-dev source-sha256=6f1497fd02409d8f83fc2e7592689f4030d950e135b11cf492cae34241f8bff7 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur et sans réseau : le magasin DBAL est testé sur
SQLite en mémoire, contre le même contrat que le magasin en mémoire, et le calendrier par des dépôts en mémoire de ses
événements et de ses lieux ; l'intégration au commerce par des commandes de `phil/commerce-bundle` tenues dans le test
lui-même. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## La cible de fuzz

`convention-tabletop-events` donne n'importe quelle entrée à `TabletopEventsReader` : il rend une programmation ou
refuse l'entrée par `InvalidImport`, rien d'autre. Son corpus, une page d'événements, est sous `tests/Fuzz/corpus`.

```sh
composer fuzz -- convention-tabletop-events
```

## Dans une application

Réglez `store: memory` dans l'environnement de test : la programmation vit alors dans le conteneur et se vide entre
les requêtes. Une horloge à vous, `clock: 'test.clock'` avec la `MockClock` de Symfony, rend l'ordre des listes
d'attente prévisible.
