<!-- phil-dev source-sha256=c4bf6436c231927c50e26c80f10cec7a65cb1b7c70bb06c20fff66443222fe4b -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur de base de données et sans réseau : les règles
des annonces, des photos et des réponses sur les vrais dépôts avec SQLite en mémoire, la recherche, l'expiration et la
purge, la photothèque, le calendrier, les demandes d'accès et d'effacement, chaque option de la configuration, et la
recette.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec la vraie photothèque : les pages
d'une annonce et d'une liste, en anglais et en français, le texte d'un membre échappé, une photo servie à l'endroit et
sans ses métadonnées, et le nombre de requêtes d'une liste.

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec plusieurs
processus qui prennent la dernière place, ferment une annonce pendant une réponse, ou la modifient pendant qu'un
modérateur l'approuve. Elle lit ses serveurs dans `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée
sans eux.

La suite de navigateur, sous `tests/Browser`, va de la liste à une annonce au clavier dans un Chrome large de 320 pixels,
avec axe-core. Elle demande un chromedriver de la version de Chrome, et est ignorée sans lui.

## Tester une application

Donnez à l'application l'horloge de `symfony/clock` dans ses tests, et avancez-la après un délai, ici les 24 heures
pendant lesquelles un auteur modifie une annonce :

```php
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

self::mockTime('+25 hours');
```

Donnez à `PhotoStore` l'alias d'un stockage en mémoire pour tester une page sans bibliothèque d'images. Le reste se lit
par les services : un test qui soumet une annonce la retrouve par `AdBoard::show()`.
