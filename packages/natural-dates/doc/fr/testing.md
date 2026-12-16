<!-- phil-dev source-sha256=2a44174071e1325b3d78946f9d3292760b32e13596a91dfc0dc9ecaa90625596 -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Chaque texte est lu à
partir du jeudi 12 novembre 2026, 15 h 30, à Toronto, à moins qu'un test ne nomme un autre moment. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzz `read`, dans `tests/Fuzz`, lit n'importe quel texte en français et en anglais, en penchant vers
l'avenir et vers le passé, et vérifie que chacun est refusé avec sa raison, ou lu comme une période qui finit après
avoir commencé, redit par sa question, puis enregistré et relu à l'identique une fois confirmé.

## Tester du code qui lit des dates

Passez vous-même le moment de référence dans le `ReadingContext` : la bibliothèque ne lit aucune horloge, si bien
qu'une lecture ne dépend que du texte et de son contexte.
