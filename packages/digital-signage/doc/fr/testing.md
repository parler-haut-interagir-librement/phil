<!-- phil-dev source-sha256=8276622042ccf43f788ea04a2515238a8a722e9f71768f9fafe355d4725c0ef5 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans réseau : les mises à jour passent par le `MockHub` de
symfony/mercure, et les listes sont celles de phil/shifts. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

Les décisions du contrôleur Stimulus, gardées dans `assets/src/screen.js`, sont testées par l'exécuteur de tests de
Node :

```sh
node --test tests/js
```

## La cible de fuzz

`digital-signage-frab` donne n'importe quelle entrée aux deux lecteurs de `FrabReader` : chacun rend un programme ou
refuse l'entrée avec `InvalidProgramme`, rien d'autre. Son corpus, un horaire dans chaque forme, est sous
`tests/Fuzz/corpus`.

```sh
composer fuzz -- digital-signage-frab
```
