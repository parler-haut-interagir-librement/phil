<!-- phil-dev source-sha256=8667e5c899730d1d3308d45858844275f80e47e3802ad830253ffe7b75e84cfd -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur et sans réseau : le magasin Doctrine tourne sur
SQLite en mémoire. Le même contrat tourne contre le magasin en mémoire et le magasin Doctrine. Dans le monodépôt,
Infection tient le paquet à 100 % des mutants couverts.

## Dans les tests d'une application

Mettez `store: memory` dans l'environnement de test : les échanges vivent alors en mémoire le temps du processus.
