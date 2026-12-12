<!-- phil-dev source-sha256=fefbcc7612e580be9199b80f60f703241d9c1623725ac36bb9b36c58bfd84b2e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données, sans hub et sans réseau : l'adaptateur
Mercure est testé avec le `MockHub` de `symfony/mercure`. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

Deux cibles de fuzz vivent dans `tests/Fuzz` :

- `collab-whiteboard-operations` lit n'importe quels octets comme une opération et vérifie qu'ils sont refusés par
  `InvalidWhiteboard`, ou lus en une opération qui se relit pareille et s'applique à un tableau dans les limites, ou y
  est refusée par `InvalidWhiteboard` seulement ;
- `collab-whiteboard-png` lit n'importe quels octets comme un export PNG et vérifie qu'ils sont refusés par
  `InvalidWhiteboard`, ou lus en un tableau qu'un nouvel export de la même image porte inchangé.

## Tester du code qui emploie un tableau

Construisez la `Collaboration` sur un `InMemoryWhiteboardStore` et un `WhiteboardUpdates` du test qui garde ce qu'il
reçoit, puis comparez la scène enregistrée, écrite par `WhiteboardFile::encode()`, et les mises à jour.
