<!-- phil-dev source-sha256=a2afb3dcf1043324d6eb16fd658ca9e9e04840b96bfbafb9b6a7d104ad62af71 -->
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

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec deux processus
qui veulent la dernière place en même temps. Elle lit ses serveurs dans `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux.

La suite de navigateur, sous `tests/Browser`, parcourt les pages au clavier dans un Chrome large de 320 pixels, avec
axe-core. Elle demande un chromedriver de la version de Chrome, et est ignorée sans lui.
