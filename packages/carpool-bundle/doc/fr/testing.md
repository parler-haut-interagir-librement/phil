<!-- phil-dev source-sha256=15f56616a8d105a0d188ea1f068b7142ec5b315088adce32b24acd1cc3709ad9 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur de base de données et sans réseau : les règles
des trajets, des places et de la liste d'attente sur le vrai dépôt avec SQLite en mémoire, les pages sur les vrais
gabarits et catalogues, la configuration, les notifications, les demandes de vie privée et la recette.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application et parcourt les pages : un trajet offert,
demandé, accepté et annulé, l'équipe qui propose une place, et le nombre de requêtes de chaque liste.

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec deux
processus qui veulent la dernière place en même temps. Elle lit ses serveurs dans `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux. Les tables de la version précédente y sont migrées avec leurs
lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse ne sont jamais mêlés.

La suite de navigateur, sous `tests/Browser`, parcourt les pages au clavier dans un Chrome large de 320 pixels, avec
axe-core. Elle demande un chromedriver de la version de Chrome, et est ignorée sans lui.
