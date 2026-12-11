<!-- phil-dev source-sha256=9d3077c4d94591a48b5199cb44a3a8ee7604b8301f925c067d01fb9973ebe0bc -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : l'horloge est la `MockClock`
de Symfony, les factures sont gardées en mémoire ou par Doctrine DBAL sur SQLite en mémoire, et un même contrat tient
les deux dépôts au même comportement. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Fuzzing

La cible de fuzz `invoicing-document` lit n'importe quels octets comme le JSON d'une facture gardée : refusé avec
`InvalidInvoice` seule, ou lu comme une facture qui se réécrit à l'identique et ne doit jamais moins que rien. Ses germes
se trouvent dans `tests/Fuzz/corpus/invoicing-document`.

```sh
vendor/bin/phil-dev fuzz invoicing-document
```
