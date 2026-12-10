<!-- phil-dev source-sha256=9862c66c62d35d7b80e42bdec8a1fd78183c15727484b245663d13fc1ed0407c -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans réseau : les réponses de Google viennent du `MockHttpClient` de
Symfony, d'après celles de sa documentation, et les noms d'hôte sont épinglés, pour qu'aucun test n'en résolve. Une clé
de compte de service est faite pour les tests, et la signature de ses assertions vérifiée avec sa clé publique. Dans le
monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Cible de fuzz

| Cible | Lit |
|---|---|
| `search-console-answers` | Des réponses que personne n'a écrites, comme liste de propriétés, rapport par requête et jour et par heure, liste de plans de site et inspection : des valeurs ou `UnreadableAnswer`, jamais une autre exception ni un avertissement ; chaque ligne a une clé par dimension, et ses nombres ne sont pas négatifs. |

```sh
vendor/bin/phil-dev fuzz search-console-answers --budget=60
```

Ses graines sont dans `tests/Fuzz/corpus/search-console-answers`.
