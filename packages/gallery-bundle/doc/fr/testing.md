<!-- phil-dev source-sha256=facf73c85e699f6aed5e49340a95e3ee27356c75a262f2c2be99a67f03003ad5 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --test tests/js
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : l'horloge est la `MockClock`
de Symfony, les albums sont gardés en mémoire ou par Doctrine sur SQLite en mémoire, et un même contrat tient les deux
dépôts au même comportement. Les dates de prise sont lues dans des images JPEG que les tests écrivent, avec leur EXIF.
Les calculs du contrôleur Stimulus s'exécutent sous le lanceur de tests de Node. Dans le monodépôt, Infection maintient
le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner le stockage Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse ou
les accents ne sont jamais confondus.

## Fuzzing

La cible de fuzz `gallery-smart-rule` lit n'importe quels octets comme le JSON d'une règle intelligente gardée : refusé
avec `InvalidGallery`, ou lu comme une règle qui se réécrit à l'identique. Ses germes se trouvent dans
`tests/Fuzz/corpus/gallery-smart-rule`.

```sh
vendor/bin/phil-dev fuzz gallery-smart-rule
```
