<!-- phil-dev source-sha256=831d1b68cc65d2e843ddddcfc25cc3dc5090ad13cae88d50085580e6c4bba7d8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : la table des objectifs vit dans SQLite en mémoire,
créée d'après le mapping, et un middleware DBAL joue la requête qui insère d'abord la rangée d'un objectif. La suite
fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, Messenger, DoctrineBundle
sur SQLite et TwigBundle. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Dans une application

Donnez au service `clock` un `Symfony\Component\Clock\MockClock` dans l'environnement de test pour faire avancer les
jours des objectifs qui comptent des jours, et créez un alias de `GoalStateRepositoryInterface` vers un stockage en
mémoire quand un test n'a pas besoin de base.

## Banc

`tests/Benchmark/MilestonesBundleBench.php` mesure un compte vers un objectif de 200 paliers sous son verrou sur
SQLite, et la lecture de sa progression :

```sh
composer bench -- -- --group=milestones-bundle
```
