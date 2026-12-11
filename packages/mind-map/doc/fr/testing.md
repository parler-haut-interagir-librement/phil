<!-- phil-dev source-sha256=5fe9d22ac37fbe0ac3c8fa07aeed09b15a71a3b99a415484e0d1d1d2160bfc4d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle écrit chaque
format et le relit, et lit des fichiers tels que d'autres outils les écrivent. Dans le monodépôt, Infection maintient
le paquet à 100 % des mutants couverts.

La cible de fuzz `mind-map-files`, dans `tests/Fuzz`, lit n'importe quels octets dans chaque format que lit la
bibliothèque et vérifie qu'ils sont refusés par `InvalidMindMap`, ou lus en une carte dont l'écriture se relit en la
même écriture.

## Tester du code qui se sert d'une carte

Construisez la carte dans le test avec les constructeurs de `Topic` et de `MindMap`, ou lisez-la avec
`MindMapJson::decode()`, et comparez ce qu'écrit `MindMapJson::encode()`. Passez aux lecteurs et à `CanvasExport` un
tireur à graine, comme `new Randomizer(new Mt19937(1))`, pour que les identifiants qu'ils tirent soient les mêmes à
chaque exécution.
