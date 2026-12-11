<!-- phil-dev source-sha256=ae6f27e1f2aa3e7c2fe079ac32dbdf64d5cb593f9b5344687d9a29c5e3c5dcf6 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle lit un fichier
tel qu'Obsidian l'écrit et vérifie qu'il est réécrit octet pour octet. Dans le monodépôt, Infection maintient le paquet
à 100 % des mutants couverts.

La cible de fuzz `json-canvas-documents`, dans `tests/Fuzz`, lit n'importe quels octets comme un fichier `.canvas`
et vérifie qu'ils sont refusés par `InvalidCanvas`, ou lus en un canevas dont l'écriture, indentée ou compacte, se
relit en la même écriture.

## Tester du code qui se sert d'un canevas

Construisez le canevas dans le test avec ses constructeurs, ou lisez-le d'un fichier de données avec
`JsonCanvas::decode()`, et comparez ce qu'écrit `JsonCanvas::encode()`, ou `Canvas::toArray()`.
