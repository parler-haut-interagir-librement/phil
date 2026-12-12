<!-- phil-dev source-sha256=8583a654f9324194728bcc7df40a91d87f23d9d77ac17bddd9cd6f82ad9b3dd8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : l'enregistreur est
testé avec la `MockClock` de `symfony/clock`. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

La cible de fuzz `heatmaps-contribution-json`, dans `tests/Fuzz`, lit n'importe quels octets comme une balise et
vérifie qu'ils sont refusés par `InvalidContribution` seule, ou lus en un chemin, au plus les clics permis, chacun deux
fractions de la page, et une bande de défilement de la page.

## Tester du code qui emploie une carte

Gardez les comptes dans un `InMemoryHeatmapStore`, enregistrez des contributions avec une `MockClock` réglée dans la
période que vous lisez, et comparez les cellules de la `ClickHeatmap` et les paliers de la `ScrollHeatmap`.
