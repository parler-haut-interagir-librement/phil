<!-- phil-dev source-sha256=c6ec674520f5cc984e59fca76700f2d6e6bb4b46e24f2df13e798b247287c822 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit une note de frais de son brouillon à son paiement et
au registre public, et lance la commande quotidienne. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

La cible de fuzz `expense-distance` lit n'importe quels octets comme une distance : refusée, ou relue comme le même
décimal à une décimale. La cible de fuzz `expense-receipt-name` donne n'importe quels octets comme nom de reçu : refusé,
ou de l'UTF-8 valide, sans espace aux bouts, sans chemin, sans caractère de contrôle ni caractère invisible.
