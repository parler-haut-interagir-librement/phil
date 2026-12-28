<!-- phil-dev source-sha256=fcf2141cbf66be114472612016b2c66384b56344a36396f469be741d9a6f9639 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Program`, `Profile`, `Mentorship`, `Meeting`, `Note` | Chaque valeur et son refus, les bornes, les états et leurs changements, qui lit une note |
| `Matcher` | L'ordre par sujets partagés, charge et identifiant, chaque raison d'écarter un mentor, les critères laissés vides, la limite |
| `Mentoring` | Chaque méthode sur des dépôts en mémoire : les verrous et leur ordre, chaque refus, une double proposition, la capacité, l'entente, le suivi, les notes et qui les lit, l'oubli d'une personne, les événements et leur ordre |
| Dépôts Doctrine | SQLite en mémoire : ce qui est gardé, les moments écrits et relus en UTC dans un processus d'un autre fuseau, les filtres et l'ordre de chaque requête, la cascade d'un programme supprimé, le verrou validé, annulé, imbriqué et relisant le profil |
| Le bundle | Ses services et options, leurs bornes, le mapping, la recette, et un noyau sur SQLite avec un écouteur des événements |

Infection tient le bundle à 100 % de mutants tués.

```sh
vendor/bin/phpunit packages/mentoring-bundle/tests
```

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente y sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

Les tests ne demandent aucun serveur : SQLite tourne en mémoire.

## Banc

`tests/Benchmark/MatcherBench.php` classe les 1 000 mentors ouverts qu'une suggestion lit au plus, chacun avec cinq
sujets et deux langues, pour un mentoré qui cherche trois sujets : environ 1,7 ms sur un portable.

```sh
composer bench
```
