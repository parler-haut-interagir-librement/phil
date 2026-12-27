<!-- phil-dev source-sha256=7c3e6d84193cb7d96fe4f0206d92164ee071630bc081934293f5933790b18636 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit une note de frais de son brouillon à son paiement et
au registre public, et lance la commande quotidienne. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente y sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

La cible de fuzz `expense-distance` lit n'importe quels octets comme une distance : refusée, ou relue comme le même
décimal à une décimale. La cible de fuzz `expense-receipt-name` donne n'importe quels octets comme nom de reçu : refusé,
ou de l'UTF-8 valide, sans espace aux bouts, sans chemin, sans caractère de contrôle ni caractère invisible.
