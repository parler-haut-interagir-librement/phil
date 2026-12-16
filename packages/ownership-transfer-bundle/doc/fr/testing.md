<!-- phil-dev source-sha256=868f11284ad58818b604796267346b0192c3d4220ca15ed7c12ad89a1c73a277 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données ni réseau : le magasin sur
SQLite en mémoire, les pages sur les vrais gabarits, routes et catalogues avec la bibliothèque en mémoire, la
configuration, l'expiration, les demandes de vie privée et la recette. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, DoctrineBundle,
SecurityBundle et TwigBundle : la table depuis le schéma de l'ORM, une offre faite et acceptée par les formulaires, un
transfert imposé, et une session trop ancienne envoyée se reconnecter avant une offre, puis ramenée à la page.

Un test qui demande un vrai serveur lit son adresse dans une variable d'environnement et est sauté sans elle :
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` font tourner le magasin sur MySQL 8.4 et PostgreSQL 17 — instants,
l'index unique dans une transaction, identifiants distincts par la casse et l'accent, le tour complet de la
bibliothèque.

## Tester une application

Mettez `store: memory` dans l'environnement de test, et inscrivez `Phil\OwnershipTransfer\InMemoryOwnerRegistry` comme
registre des propriétaires : `own()` donne son propriétaire à une ressource, `roleOf()` lit le rôle qu'a gardé un ancien
propriétaire. Un test qui connecte un membre par `KernelBrowser::loginUser()` n'a pas de preuve d'une connexion
récente : il se connecte par le formulaire du pare-feu pour atteindre la page d'une ressource.
