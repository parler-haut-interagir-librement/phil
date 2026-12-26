<!-- phil-dev source-sha256=8102ec3c9b07a68749ce49cf9b030f5e12dd27ef73e01b3f53e4b537f118bccf -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, roule sans noyau, sans serveur de base de données et sans réseau. Les magasins
passent le même contrat en mémoire et sur SQLite en mémoire, par DBAL. La suite vérifie la barre de part et d'autre de
30 %, les échéances des engagements à travers les mois courts, les années bissextiles, le changement d'année et un
fuseau horaire en retard sur UTC, les remboursements retirés ligne par ligne, et chaque refus avec sa raison. Dans le
monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `donation-line`, dans `tests/Fuzz`, lit n'importe quelle chaîne comme l'identifiant vendable de la
ligne d'un don, tel qu'un panier l'envoie, et vérifie qu'elle est refusée, ou lue en une ligne qui réécrit le même
identifiant.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite boutique, avec tous les paquets facultatifs puis
sans chacun, et suit des dons du panier aux courriels, aux reçus fiscaux, aux remboursements et à l'effacement, et un
engagement par les abonnements qui le prélèvent, mis en pause et repris de part et d'autre d'un changement d'heure. Elle
tourne dans une application, comme le monodépôt, et est sautée dans le paquet installé seul.

La suite d'intégration, sous `tests/Integration`, fait tourner les magasins sur MySQL 8.4 et PostgreSQL 17, avec
plusieurs processus qui remboursent, changent ou annoncent les mêmes dons en même temps. Elle lit ses serveurs dans
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux.

## Tester du code qui utilise le bundle

Construisez les fonds avec `ConfiguredFunds` et les tableaux de la configuration, et gardez les dons et les
engagements dans `InMemoryDonations` et `InMemoryPledges`. Passez chaque moment explicitement : le domaine ne lit jamais
l'horloge.
