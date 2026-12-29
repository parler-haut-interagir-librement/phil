<!-- phil-dev source-sha256=8a9d8109a46b21878f7ee7b49c2ac29d689cbafa92db1b3de0a60eabf49433be -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : l'horloge est la `MockClock`
de Symfony, les factures sont gardées en mémoire ou par Doctrine DBAL sur SQLite en mémoire, et un même contrat tient
les deux dépôts au même comportement. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Les tests sur un serveur

`tests/Integration` fait deux changements d'une même facture en même temps, le second dans son propre processus, sur
MySQL, PostgreSQL et MariaDB. Chaque serveur est lu dans sa variable, et ses tests sont sautés sans elle :
`PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` et `PHIL_TEST_MARIADB_URL`. Ils suppriment et créent la table des
factures : nommez une base qui ne contient rien d'autre.

```sh
PHIL_TEST_MYSQL_URL='mysql://user:password@127.0.0.1:3306/invoicing_test?serverVersion=8.4' vendor/bin/phpunit --no-configuration tests/Integration
```

## Fuzzing

La cible de fuzz `invoicing-document` lit n'importe quels octets comme le JSON d'une facture gardée : refusé avec
`InvalidInvoice` seule, ou lu comme une facture qui se réécrit à l'identique et ne doit jamais moins que rien. Ses germes
se trouvent dans `tests/Fuzz/corpus/invoicing-document`.

```sh
vendor/bin/phil-dev fuzz invoicing-document
```
