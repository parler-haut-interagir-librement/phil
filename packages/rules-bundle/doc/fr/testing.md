<!-- phil-dev source-sha256=23a30ea91b9208a65b9f7eee5035a8ca769f9cd51ff66d3a438e35bf2806068e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : le modèle d'une
règle nommée et ses formes, les portées et leurs registres, les faits des fournisseurs, le registre des règles sur un
stockage en mémoire — révisions, portées, règles compilées une fois par requête, règles brisées, événements —, le
voter, les commandes sur des fichiers temporaires, la configuration, la passe du compilateur et l'attribut.

La suite fonctionnelle, sous `tests/Functional`, fait tourner le bundle dans une application de FrameworkBundle, de
DoctrineBundle sur SQLite en mémoire et de SecurityBundle : les types d'un attribut et d'une étiquette dans leurs
portées, les règles conservées, révisées et retirées par Doctrine, une sauvegarde, un retrait et un ajout refusés sur
une révision périmée, les pages du stockage, les événements, le voter avec un fournisseur de faits autoconfiguré, et
les commandes.

La suite d'intégration, sous `tests/Integration`, définit, révise, retire et redéfinit une règle sur MySQL, MariaDB et
PostgreSQL, chacun lu de sa variable : `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL`, `PHIL_TEST_POSTGRESQL_URL`. Sans
la variable, l'essai est sauté.

Le banc d'essai, `tests/Benchmark/NamedRuleBench.php`, décide d'une centaine de cours pour une personne, chacun derrière
sa propre règle nommée de prérequis : d'abord en lisant et en compilant chaque règle, comme le fait la première page
d'une requête, puis avec les règles compilées, comme le fait le reste de la requête.

```sh
composer bench
```

Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.
