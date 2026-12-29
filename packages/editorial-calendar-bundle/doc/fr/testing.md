<!-- phil-dev source-sha256=b6b1dc9d11825120a9344e6a1cb6f93501a16467f54d5012a8fd75f909fafc2b -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur de base de données et sans réseau : la
planification, les lots, les publications et leurs échecs sur les vrais dépôts avec SQLite en mémoire, les jours de
changement d'heure, les droits, les flux, et chaque option de la configuration.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application : les pages en anglais et en français, qui
voit chacune d'elles, ce qu'une personne a écrit échappé, une idée menée jusqu'à un lot publié sans JavaScript, les
adresses secrètes de comptes désactivés ou sans le droit, et le nombre de requêtes.

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec plusieurs
processus qui publient, modifient ou joignent le même lot au même instant. Elle lit ses serveurs dans
`PHIL_TEST_MYSQL_URL`, qui peut nommer un serveur MariaDB, et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux.

La suite de navigateur, sous `tests/Browser`, ouvre chaque page dans un Chrome sans fenêtre de 320 pixels de large avec
axe-core, et déplace un élément avec les événements d'un glissement. Elle est ignorée sans chromedriver. Un glissement
avec un vrai pointeur et un lecteur d'écran restent à essayer par une personne.

## Dans votre application

Nommez un `ContentPublisher` des tests qui note les éléments reçus, et figez le service `clock` avec le `MockClock` de
`symfony/clock` : `Publications::publishDue()` publie alors ce qui est dû à ce moment, sans la commande.
