<!-- phil-dev source-sha256=d3eca629df1c626e8420bad54b0edb58b2c61f466b4cadef16b4361e71afcf7b -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| Heures, plages, jours | Chaque forme écrite, les refus, les plages après minuit, les chevauchements |
| `OpeningHours`, `SpecialHours` | Ouvert ou non aux limites et dans d'autres fuseaux horaires, la veille au soir, les heures spéciales, les prochaines ouvertures, les suites |
| `HoursText`, `OpeningHoursSchema`, `OpeningHoursArray` | Les lignes, les libellés, les spécifications, l'aller-retour et chaque refus |

Infection exige que la bibliothèque tue 100 % des mutants.

```sh
vendor/bin/phpunit packages/opening-hours/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark/` mesurent `nextOpening()` pour des lieux ouverts et toujours fermés,
avec jusqu'à cent périodes spéciales. Depuis la racine du monodépôt :

```sh
composer bench -- packages/opening-hours/tests/Benchmark
```
