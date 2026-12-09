<!-- phil-dev source-sha256=dceaf6bfb1e8e761e2f3c9c357ebef0b58a925c5ebf4b812af2deece5ff3b726 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau : le magasin
Doctrine est testé sur SQLite en mémoire, contre le même contrat que le magasin en mémoire, et l'adaptateur commerce
contre les vraies ventes différées de phil/commerce-bundle, gardées en mémoire. Dans le monodépôt, Infection tient le
paquet à 100 % des mutants couverts.

Le paquet ne lit aucun texte d'inconnus au-delà de ce que le noyau commerce a déjà vérifié, et n'a pas d'analyseur à
lui : il ne déclare aucune cible de fuzz.

## Tester du code qui emploie le bundle

Réglez `store: memory` : les sorties et les précommandes restent en mémoire jusqu'à la fin du processus, et la remise à
zéro du noyau entre les requêtes les vide. Donnez au service d'horloge une `Symfony\Component\Clock\MockClock` pour
avancer jusqu'au verrouillage et jusqu'à la sortie.
