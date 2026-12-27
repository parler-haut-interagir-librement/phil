<!-- phil-dev source-sha256=45d06c273f6d42e9db1c0eb484356701dc64a59e5caa456999d827835ee432f5 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau ; les magasins du genre `doctrine` tournent
sur SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une petite application — Doctrine sur
SQLite, Twig, Symfony Security par HTTP Basic, un KMS en mémoire — et demande les deux pages en anglais et en français.
Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute le magasin des besoins d'accès sur MySQL 8.4 et PostgreSQL 17,
à `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux : les tables de la version précédente
sont migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux participants qui diffèrent par la casse,
les accents ou une espace finale ne sont jamais mêlés.

## Dans une application

Mettez `store: memory` dans l'environnement de test pour garder les renseignements sans base de données, et nommez un
KMS de test comme `Symfony\Component\KeyManagement\Test\InMemoryKms` dans `access_needs.kms`.
