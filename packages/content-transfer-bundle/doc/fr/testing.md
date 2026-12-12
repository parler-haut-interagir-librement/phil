<!-- phil-dev source-sha256=7abe18d6271ee97e70955f1789b3024047fede9dac27eab9fb97504a446b7c4d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données ni réseau : les tables sur
SQLite en mémoire, deux imports du même élément en même temps, le tirage par phil/safe-http sur un client simulé,
l'export, les commandes, la configuration et la recette. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

Un test qui a besoin d'un vrai serveur lit son URL dans une variable d'environnement et est sauté sans elle :
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` font tourner les tables sur MySQL 8.4 et PostgreSQL 17 —
identifiants distincts par la casse et l'accent, un paquet de plusieurs mégaoctets, un transfert importé puis reçu de
nouveau en mises à jour.

## Tester une application

Mettez `store: memory` dans l'environnement de test. Un site cible en mémoire, fixture propre à l'application, reçoit
un paquet construit par `Phil\ContentTransfer\Exporter` et `PackageJson::encode()` au moyen de
`ContentTransfers::receive()` ; un tirage se teste avec un `SafeHttpClient` sur le `MockHttpClient` de Symfony, son
hôte résolu vers une adresse publique par l'argument `resolve` du client.
