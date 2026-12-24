<!-- phil-dev source-sha256=02a6c4ca44b9f38172a90c7e9da81fa0cfc2c1527912b0e64ba74c10ceb943a8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau. Les stockages passent le même contrat en
mémoire et sur SQLite en mémoire, par DBAL. La suite vérifie l'échéancier à travers les mois courts, les années
bissextiles et un fuseau horaire en retard sur UTC, la date butoir sur un versement et après, la fin du délai de
correction à la seconde près, les plans ouverts sur les ventes différées et les paiements de `phil/commerce-bundle`, et
chaque refus avec sa raison. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzzing `schedule`, dans `tests/Fuzz`, lit n'importe quel total, nombre, intervalle et début, et vérifie
que les conditions sont refusées, ou donnent un échéancier dont la somme est le total, dont les versements diffèrent
d'un cent au plus, le plus grand d'abord, et tombent dans l'ordre à partir du début.

## Tester du code qui utilise le bundle

Construisez les conditions avec `ConfiguredTerms` et les tableaux de la configuration, et gardez les plans dans
`InMemoryPaymentPlans`, ou réglez `store: memory`. Passez chaque moment explicitement : aucune classe ne lit l'horloge.
