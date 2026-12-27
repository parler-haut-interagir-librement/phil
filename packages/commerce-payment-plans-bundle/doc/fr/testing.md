<!-- phil-dev source-sha256=6e5ada3bd0529bb8e3c13de3a9bfdd5b82b8ff98700f0e2af2e4c72471cfc3a2 -->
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

La suite d'intégration, sous `tests/Integration`, exécute le stockage des plans sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux : les tables de la version précédente sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux numéros de commande qui diffèrent par la
casse ne sont jamais mêlés.

La cible de fuzzing `schedule`, dans `tests/Fuzz`, lit n'importe quel total, nombre, intervalle et début, et vérifie
que les conditions sont refusées, ou donnent un échéancier dont la somme est le total, dont les versements diffèrent
d'un cent au plus, le plus grand d'abord, et tombent dans l'ordre à partir du début.

## Tester du code qui utilise le bundle

Construisez les conditions avec `ConfiguredTerms` et les tableaux de la configuration, et gardez les plans dans
`InMemoryPaymentPlans`, ou réglez `store: memory`. Passez chaque moment explicitement : aucune classe ne lit l'horloge.
