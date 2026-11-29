<!-- phil-dev source-sha256=5433a012a07c322879ce66e0fc8ab9c2e88929f5b532557fc16e3f894c92faa1 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
réglage d'un emplacement, chaque nom et chaque texte à sa limite et un pas au-delà, les rangées d'un onglet, les
ensembles de champs importés sous des préfixes avec leurs règles renommées, l'ordre de lecture des règles et chaque
refus d'une mise en page, la vérification des types, chaque clé et chaque refus du lecteur de définitions ainsi que la
définition réécrite, la mise en page lue à partir d'attributs, et la décision sur les soumissions : emplacements
masqués, en lecture seule et modifiables, emplacements toujours sauvegardés, poignées omises, variables de contexte et
ce que lisent les règles après chaque emplacement. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

## La cible de fuzzing

`tests/Fuzz/layout.php` donne au lecteur de définitions des mises en page que personne n'a écrites, en JSON : chacune
est lue ou refusée avec `InvalidLayout`, jamais autrement ; une mise en page qu'il lit écrit une définition qu'il relit
comme la même définition, et le juge décide d'une soumission vide sur elle. Dans le monodépôt, `composer fuzz` l'exécute
à partir des germes de `tests/Fuzz/corpus/layout`.

## Le banc d'essai

`tests/Benchmark/FieldLayoutBench.php` lit une mise en page de cinq cents emplacements répartis en dix onglets, dont un
tiers est affiché sous une règle et un tiers verrouillé sous une autre, et juge une soumission complète sur elle. Dans le
monodépôt, `composer bench` l'exécute.
