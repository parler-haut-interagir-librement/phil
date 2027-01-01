<!-- phil-dev source-sha256=2a510e2eab6ac304c6dfcd3cc0aaa4f3244bcf93d879168a2b89decd9c080046 -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie la forme
des jeux, des champs et des cellules à leurs bornes, l'ordre des vérifications d'une publication, la suppression des
petits nombres et la suppression complémentaire sur des tableaux à une et deux dimensions, les versions retirées quand
le seuil a monté, le retrait par la revue pour chaque statut du registre, le CSV écrit et neutralisé, et les
descriptions Data Package, DCAT et schema.org. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

Le paquet écrit des cellules qu'il n'a pas choisies dans un fichier que d'autres programmes ouvrent. Sa cible de fuzz,
`open-data-csv`, vérifie que tout octet donné comme cellule texte, entière, numérique ou date est refusé par le champ,
ou écrit dans un fichier CSV qui se relit tel quel, une formule possible derrière une apostrophe :

```sh
vendor/bin/phil-dev fuzz open-data-csv
```

## Tester du code qui publie des données ouvertes

Utilisez `InMemoryVersionStore` et `InMemoryAnonymizationStatuses`, fixez le statut d'une ligne par `set()`, et passez
chaque moment explicitement : aucune méthode ne lit l'horloge.
