<!-- phil-dev source-sha256=8ff81e93974d95a3f2a1ef4fcd62f973bc349e021a07a22a0a9b1490b6fe1f90 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | Ce qu'elle exécute |
|---|---|
| `tests/Unit` | Sans noyau ni réseau : la configuration, les règles de contribution, les pages avec leurs routes et leurs gabarits, les demandes de vie privée sur SQLite en mémoire |
| `tests/Functional` | Les pages dans un noyau, avec son pare-feu et sa session |
| `tests/Integration` | Un élément mis dans plusieurs listes, puis l'export et l'effacement, sur MySQL 8.4 et PostgreSQL 17, lus dans `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` ; sautée sans elles |
| `tests/Browser` | Les pages dans un Chrome sans fenêtre de 320 pixels de large, au clavier, en anglais et en français, contrôlées par axe-core ; sautée sans chromedriver |

Les tests de la librairie couvrent son magasin sur les deux serveurs.

## Dans une application

`store: memory` garde les listes dans la mémoire du processus, pour les tests fonctionnels, sans tables.
