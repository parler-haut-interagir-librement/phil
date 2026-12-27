<!-- phil-dev source-sha256=31c80ef3ef306cfec20be26f2024e6a25809f145d51bf48106f27c4d7581a04e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit la période payée d'un abonnement jusqu'à l'adresse de
la carte de membre. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner le stockage Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse ou
les accents ne sont jamais confondus.

La cible de fuzz `membership-card-code` lit n'importe quels octets comme le code d'une carte scannée : refusé, ou relu
tel quel, 32 chiffres hexadécimaux minuscules.
