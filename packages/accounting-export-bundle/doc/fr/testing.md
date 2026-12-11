<!-- phil-dev source-sha256=146e264cfdce98f15df2654607a60d06794b31079b99406afbc4eb3a1514c5c4 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : les versements sont construits
dans les tests, et les reçus sont ceux de phil/commerce-bundle, émis de commandes que les tests passent. Dans le
monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Fuzzing

La cible de fuzz `accounting-csv` écrit en CSV une écriture dont le libellé est n'importe quel texte que le bundle
accepte, et la relit avec un lecteur CSV : chaque rangée a ses sept cellules, le libellé revient tel qu'écrit, et il ne
reste aucune cellule qu'un tableur exécuterait. Ses germes se trouvent dans `tests/Fuzz/corpus/accounting-csv`.

```sh
vendor/bin/phil-dev fuzz accounting-csv
```
