<!-- phil-dev source-sha256=3f84c4655f67d7d0e41279ee72c882b59c2f225d2f1e05f6758d7f559fb9a984 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit la période payée d'un abonnement jusqu'à l'adresse de
la carte de membre. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `membership-card-code` lit n'importe quels octets comme le code d'une carte scannée : refusé, ou relu
tel quel, 32 chiffres hexadécimaux minuscules.
