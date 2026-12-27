<!-- phil-dev source-sha256=02fcb49ea1087102234b6e3a75d60cd02e399b1a1ac4acc9bfa92c90bfb7336e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Partie | Ce qui est couvert |
|---|---|
| Mots, phrases, exclusions | Espaces de toutes les largeurs, ponctuation, chaque paire de guillemets, guillemets jamais fermés, ce qui touche une exclusion |
| Filtres et étiquettes | Chaque sorte de valeur et ses bornes, comparaisons et intervalles, `today` tard le soir, options, ce qui est laissé de côté et pourquoi |
| Places | Accents en un et en deux points de code, émojis, texte coupé à sa limite |
| Accents | Le même texte, composé ou non, demande la même chose et a les mêmes problèmes ; noms et choix déclarés en deux points de code ; textes plus longs une fois composés |
| Requêtes | Sélections, options, clauses ajoutées et retirées, chaque requête réécrite et relue pareille |
| Problèmes | Chaque message en anglais et en français, avec les mêmes paramètres |
| Textes hostiles | Octets qui ne sont pas de l'UTF-8, `pcre.backtrack_limit` très bas, temps pris par les pires textes aux plus grandes limites |

La suite, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

## Fuzzing

L'analyseur a une cible de fuzzing, lancée sur des entrées que personne n'a écrites à partir des graines de
`tests/Fuzz/corpus/search-query`. Il ne lance aucune exception, reste dans ses limites, donne à chaque problème sa
place dans le texte tapé, lit la même chose que les accents soient composés ou non, et écrit une requête qui demande la
même chose une fois relue. Depuis la racine du monodépôt :

```sh
composer fuzz -- search-query
```

## Tester votre propre code

Lisez un texte écrit à la main et donnez à l'analyseur un instant fixe, pour que `today` soit toujours le même jour. Une
`Query` se construit aussi à partir de clauses, sans analyseur.
