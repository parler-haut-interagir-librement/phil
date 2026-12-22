<!-- phil-dev source-sha256=60bed35abf049eab31b15ab911ff644f4e1249ba5bebb55c8fc329aa4f700b9b -->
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

## Dans une application

Mettez `store: memory` dans l'environnement de test pour garder les renseignements sans base de données, et nommez un
KMS de test comme `Symfony\Component\KeyManagement\Test\InMemoryKms` dans `access_needs.kms`.
