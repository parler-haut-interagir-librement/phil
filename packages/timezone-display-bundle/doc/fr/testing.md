<!-- phil-dev source-sha256=0b3082084e99d08ab7f9b6a6244a2359771dd160aab931e7d7ea31e7d9aef8f8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau : les deux
magasins, sur SQLite en mémoire et dans la mémoire de PHP, les fonctions Twig sur les vrais gabarits et catalogues, le
formulaire de la proposition et sa réponse, la configuration, les demandes de vie privée et la recette. Dans le
monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, DoctrineBundle,
SecurityBundle et TwigBundle : la table tirée du schéma de l'ORM, une page qui emploie chaque fonction, et la
proposition acceptée et refusée par son formulaire, comme l'envoie un navigateur sans JavaScript.

Un test qui a besoin d'un vrai serveur lit son adresse dans une variable d'environnement et est sauté sans elle :
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` font tourner le magasin sur MySQL 8.4 et PostgreSQL 17 — les
booléens de chaque pilote, la première ligne écrite dans la transaction de l'application, des identifiants distincts
par la casse et l'accent.

## Tester une application

Mettez `store: memory` dans l'environnement de test. Un test qui connecte un membre voit la proposition jusqu'à ce
qu'il y réponde ; pour l'éviter, enregistrez d'abord un fuseau dans le magasin par `AccountTimeZoneStoreInterface`.
