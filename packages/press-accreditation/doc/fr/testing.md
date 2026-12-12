<!-- phil-dev source-sha256=31853162da1f2d76bf2076e24a4dac988c20dbff7b0c79502e25f47827c66221 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Elle vérifie chaque
décision qu'une demande permet et refuse, les pistes qu'une demande rangée peut tenir, le recours décidé par un autre
réviseur, les places d'un rôle, les numéros de badge jamais donnés deux fois, les retombées gardées après la purge, la
purge de part et d'autre de son jour, et chaque refus de la forme rangée avec sa place. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

La cible de fuzzing `press-desk-json`, dans `tests/Fuzz`, lit n'importe quels octets comme un bureau rangé et vérifie
qu'ils sont refusés avec `InvalidAccreditation`, ou lus en un bureau dont l'écriture se relit en la même écriture, dont
chaque badge n'est tenu qu'une fois, et dont les comptes font le total de ses demandes.

## Tester du code qui utilise un bureau

Bâtissez les bureaux avec `PressDesk::of()`, ou lisez-les avec `PressDeskJson::decode()`, et passez chaque moment
explicitement : aucune méthode ne lit l'horloge.
