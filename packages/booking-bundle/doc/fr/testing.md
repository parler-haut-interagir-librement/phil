<!-- phil-dev source-sha256=a4558b71860b6f122dab70be2ded316a9c1927c693b7b5304b6147cae03ddb82 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur de base de données et sans réseau : les
rendez-vous, les liens, les propositions, les dépôts et les forfaits sur le vrai `Reservations` de
`phil/reservation-bundle` avec SQLite en mémoire, les pages sur les vrais gabarits, formulaires et catalogues, la
configuration, les demandes de vie privée et la recette.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application, une fois avec tous les bundles
facultatifs et une fois sans aucun, et parcourt les pages : un rendez-vous réservé, déplacé et annulé, un dépôt, une
retenue qui expire, des questions, un forfait, un lien privé et une proposition.

La suite d'intégration, sous `tests/Integration`, exécute le stockage sur MySQL 8.4 et PostgreSQL 17, avec plusieurs
processus qui veulent la même heure, le même lien, la même proposition ou la même séance à la fois, ou qui paient un
dépôt pendant que le rendez-vous est annulé. Elle lit ses serveurs dans `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux. Les tables de la version précédente y sont migrées avec leurs
lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les accents ou une
espace finale ne sont jamais mêlés.

La suite de navigateur, sous `tests/Browser`, parcourt les pages au clavier dans un Chrome large de 320 pixels, avec
axe-core, puis réserve dans le cadre d'un autre site. Elle demande un chromedriver de la version de Chrome, et est
ignorée sans lui.

## Fuzz

La cible de fuzz `booking-planning` lit n'importe quels octets comme un programme d'au plus 32 séances et d'au plus
trois salles, et vérifie qu'une pénurie est signalée exactement quand il faut plus de salles que prévu, que chacune
manque d'au moins une salle et nomme une séance, et que le temps d'une salle se situe entre son plus long engagement
et la somme de tous.

```sh
vendor/bin/phil-dev fuzz booking-planning
```
