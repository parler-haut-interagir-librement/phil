<!-- phil-dev source-sha256=d4dedd7c7f8d5bc35d14f18bee047175714b58fdc2c7e6e4a9ec91781d92edb9 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Announcements`, `Release`, `News` | Les notes et les nouvelles par migration, l'ordre de l'exécution, les locales, une note ou une nouvelle annoncée une fois, ce qui est refusé, le vidage |
| `Channel`, `Messages` | Les notes et les nouvelles d'une locale, les en-têtes et les liens, les titres numérotés et leur place, la coupe à une espace, les longueurs en caractères, les bornes d'un canal |
| `Announcer`, `ChatterPublisher` | Chaque canal informé, un message refusé qui ne fait pas perdre les suivants, une erreur par canal avec le nombre de messages manquants, le transport du message de clavardage |
| `AnnouncingMigrationFactory`, `AnnouncingMigrator`, `AnnouncingMigration` | De vraies migrations Doctrine sur SQLite en mémoire : une annonce par exécution, une migration sautée et une migration simple, une exécution à blanc, une exécution échouée avec et sans tout ou rien, rien à exécuter, des notes laissées par une tentative antérieure, une migration qui n'a pas reçu les annonces |
| Ce qui attend, dans `AnnouncingMigrator` | Une exécution échouée puis une réussie, l'ordre des versions, une migration exécutée de nouveau ou annulée, une exécution vers le bas, une exécution à blanc, une panne en gardant ou en prenant, journalisée |
| `DbalPendingAnnouncements` | Sur MySQL 8.4, MariaDB 11.8, PostgreSQL 17 et un fichier SQLite : un déploiement qui échoue après un `ALTER TABLE`, repris sur une autre connexion ; la table créée puis supprimée ; une transaction laissée ouverte, un filtre de schéma, une base primaire et sa copie, une base en mémoire |

Les tests sur un serveur lisent son adresse dans l'environnement et sont sautés sans elle :

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_MARIADB_URL='mysql://phil:phil@127.0.0.1:13307/phil_test?serverVersion=11.8.10-MariaDB' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/migration/tests
```

## Bancs d'essai

Les sujets de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. Depuis la racine du
monodépôt :

```sh
composer bench -- packages/migration/tests/Benchmark
```
