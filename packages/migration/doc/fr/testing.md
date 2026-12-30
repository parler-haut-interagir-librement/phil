<!-- phil-dev source-sha256=0953d3c61f0d5e62b05846f6bd6987ad9f857f3ebf9668673acf1a41dbe7ede8 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Announcements`, `Release`, `News` | Les notes et les nouvelles par migration, l'ordre de l'exécution, les locales, une note ou une nouvelle annoncée une fois, ce qui est refusé, le vidage |
| `Channel`, `Messages` | Les notes et les nouvelles d'une locale, les en-têtes et les liens, les titres numérotés et leur place, la coupe à une espace, les longueurs en caractères, les bornes d'un canal |
| `Announcer`, `ChatterPublisher` | Chaque canal informé, un message refusé qui ne fait pas perdre les suivants, une erreur par canal avec le nombre de messages manquants, le transport du message de clavardage |
| `AnnouncingMigrationFactory`, `AnnouncingMigrator`, `AnnouncingMigration` | De vraies migrations Doctrine sur SQLite en mémoire : une annonce par exécution, une migration sautée et une migration simple, une exécution à blanc, une exécution échouée avec et sans tout ou rien, rien à exécuter, des notes laissées par une tentative antérieure, une migration qui n'a pas reçu les annonces |

```sh
vendor/bin/phpunit packages/migration/tests
```

## Bancs d'essai

Les sujets de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. Depuis la racine du
monodépôt :

```sh
composer bench -- packages/migration/tests/Benchmark
```
