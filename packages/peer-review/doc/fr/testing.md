<!-- phil-dev source-sha256=cd93c23570a5d768aacccac9cec8919f7f0b4112199fac77b1843306e97bb195 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : le service est testé
avec le stockage en mémoire, une horloge *mock* et un répartiteur d'événements qui enregistre, et le calculateur de
notes sur des chiffres calculés à la main. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

## Le banc d'essai

`tests/Benchmark/PeerReviewBench.php` mesure les deux appels lourds d'un grand cours : répartir trois correcteurs sur
chacun de mille travaux avec cinquante conflits déclarés, puis noter les trois mille évaluations qui suivent sur une
grille de cinq critères. Dans le monodépôt, `composer bench` l'exécute.
