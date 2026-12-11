<!-- phil-dev source-sha256=4867757eeac4288a5fb694502d57d9e3f80a5ea723b527a3e20b2dbde45f60ae -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Elle écrit chaque menu
et le relit, et vérifie chaque refus avec sa place. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

La cible de fuzz `qr-menu-json`, dans `tests/Fuzz`, lit n'importe quels octets comme un menu rangé et vérifie qu'ils
sont refusés par `InvalidMenu`, ou lus en un menu dont l'écriture se relit en la même écriture, et que la page et le
JSON-LD affichent.

## Tester du code qui se sert d'un menu

Bâtissez le menu dans le test avec les constructeurs, ou lisez-le avec `MenuJson::decode()`, et comparez ce
qu'écrit `MenuJson::encode()`. Passez à `Spot::create()` un générateur aléatoire à graine, comme
`new Randomizer(new Mt19937(1))`, pour que le jeton tiré soit le même à chaque passage.
