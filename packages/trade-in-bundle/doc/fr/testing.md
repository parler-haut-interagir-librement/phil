<!-- phil-dev source-sha256=fef03e291dc6b455fc2e1df5c3d3f15a49d6a0dfea108b284bc8e8ea34301334 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau ; le stockage `doctrine` est testé sur SQLite en
mémoire, contre le même contrat que le stockage `memory`. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

## La cible de fuzz

`trade-in-document` lit n'importe quelle entrée comme une reprise stockée : elle est refusée par `InvalidTradeIn` seule,
ou lue comme une reprise qui se réécrit à l'identique et ne paie jamais moins que son offre. Son corpus, un document par
statut, est sous `tests/Fuzz/corpus`.

```sh
composer fuzz -- trade-in-bundle
```
