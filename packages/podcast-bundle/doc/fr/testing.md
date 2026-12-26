<!-- phil-dev source-sha256=09330a07a9628620d59d510506979f1b48f1b995d74e2d81d4207f77dfb7ca2e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur de base de données et sans réseau : les règles
des balados et des épisodes sur les vrais dépôts avec SQLite en mémoire, les fils, l'import d'un fil servi de la
mémoire, les fichiers, les téléchargements, chaque option de la configuration, et la recette.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application : les pages en anglais et en français,
ce qu'une personne a écrit échappé, un épisode fermé qui répond comme un épisode inexistant, les fils privés, un fichier
audio envoyé par parties, et le nombre de requêtes.

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec jusqu'à vingt
processus qui comptent un téléchargement, émettent un fil privé ou prennent un slug au même instant. Elle lit ses
serveurs dans `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux.
