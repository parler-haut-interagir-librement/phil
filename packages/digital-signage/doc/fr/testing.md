<!-- phil-dev source-sha256=d61aa42442c30d36c0e841b8b42d6df8068a7e9f95358e25298dab8c63ad6366 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans réseau : les mises à jour passent par le `MockHub` de
symfony/mercure, et les listes sont celles de phil/shifts. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

Le contrôleur Stimulus et ses décisions, gardées dans `assets/src/screen.js`, sont testés par l'exécuteur de tests de
Node :

```sh
node --test --import ./tests/js/register.mjs tests/js/*.test.mjs
```

## La cible de fuzz

`digital-signage-frab` donne n'importe quelle entrée aux deux lecteurs de `FrabReader` : chacun rend un programme ou
refuse l'entrée avec `InvalidProgramme`, rien d'autre. Son corpus, un horaire dans chaque forme, est sous
`tests/Fuzz/corpus`.

```sh
composer fuzz -- digital-signage-frab
```
