<!-- phil-dev source-sha256=7778dbfb228965807f97b35ee8e6c1f699e5164089cab4aa1614f5b3c56a734a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : le pont est testé
contre les modèles de commande, de paiement et de remboursement de `phil/commerce-bundle`, gardés en mémoire, et les
magasins en mémoire de `phil/digital-downloads`. Les pages sont testées sur de vrais Twig, routage et traduction, avec
les gabarits, les routes et les catalogues du bundle, un transport de courriel qui enregistre, et un PDF vraiment
marqué. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Un test qui a besoin d'un vrai serveur — MySQL, PostgreSQL, Gotenberg — lit son URL dans une variable d'environnement
et est ignoré sans elle : `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` et `PHIL_GOTENBERG_URL`.

Un test qui appelle un service HTTP est marqué `#[UseRecord]` et rejoue, hors ligne, le fichier HAR versionné à côté de
lui ; `SYMFONY_HTTP_RECORDER=record` l'enregistre de nouveau contre le vrai service, avec ses secrets masqués.
