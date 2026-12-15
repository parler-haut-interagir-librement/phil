<!-- phil-dev source-sha256=064f5d638bf8504e40ef542e22534ca1819c4839328c8dbfe65bf1e8b4ca19fb -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
état d'une délégation aux bornes de sa fenêtre, les droits qui manquent à qui accorde et ceux qui sont retenus, les
contextes, les tuteurs et la remise du compte, les changements de compte avec leur chaîne, leur limite et leur retour,
et les délégations qui finissent pendant un quart. Dans le monodépôt, Infection maintient le paquet à 100 % des
mutants couverts.

Le paquet ne lit aucun octet non fiable : il n'a donc pas de cible de fuzz.

## Tester du code qui se sert des délégations

Utilisez `InMemoryDelegationStore` et `InMemoryActingStore`, implémentez `Contract\Minors` avec un tableau, et passez
chaque moment explicitement : aucune méthode ne lit l'horloge.
