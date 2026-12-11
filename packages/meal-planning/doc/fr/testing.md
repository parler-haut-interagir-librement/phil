<!-- phil-dev source-sha256=74686c06c35207a8a4f15efc9166db5c407308d3e001efdeac6901837def3ea9 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Elle vérifie les plats
que chaque ensemble de besoins peut manger, les régimes impliqués, les quantités arrondies vers le haut, la feuille de
cuisine et les étiquettes d'une fin de semaine avec d'autres choix et des assiettes à part, la purge de part et d'autre
de son jour, et chaque refus de la forme rangée avec sa place. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

La cible de fuzzing `meal-planning-json`, dans `tests/Fuzz`, lit n'importe quels octets comme un plan rangé et vérifie
qu'ils sont refusés avec `InvalidMealPlan`, ou lus en un plan dont l'écriture se relit en la même écriture, et dont la
feuille de cuisine sert chaque invité d'un repas une fois par service.

## Tester du code qui utilise un plan

Bâtissez les plans avec `MealPlan::of()`, ou lisez-les avec `MealPlanJson::decode()`, et passez chaque jour
explicitement : aucune méthode ne lit l'horloge.
