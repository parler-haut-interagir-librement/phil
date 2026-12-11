<!-- phil-dev source-sha256=cd800186ccb9436c1a40f375ac44dab88ba0da8b7c40434055ad6089df64b6b1 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie que les
parts de chaque méthode s'additionnent à la dépense, les conversions de part et d'autre d'une demi-unité et à la
limite des entiers, les relevés et les plans de règlement d'un groupe avec un litige, et chaque refus de la forme
rangée avec sa place. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzz `expense-split-json`, dans `tests/Fuzz`, lit n'importe quels octets comme un groupe rangé et vérifie
qu'ils sont refusés par `InvalidGroup`, ou lus en un groupe dont l'écriture se relit en la même écriture, et dont les
soldes s'additionnent à zéro.

## Tester du code qui utilise un groupe

Construisez les groupes avec `Group::of()`, ou lisez-les avec `GroupJson::decode()`, et passez chaque jour et chaque
moment explicitement : aucune méthode ne lit l'horloge. Seul `SecretLink::issue()` tire des octets au hasard ; donnez
plutôt un jeton fixe à `fromToken()`.
