<!-- phil-dev source-sha256=4679a49bc4dbceb462543abac4aa41a2469a65c5bdfcdcbd82b19eeb880c57d4 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans réseau et sans serveur de base de données : Google répond
par le client *mock* de Symfony derrière `phil/safe-http`, et le magasin Doctrine est testé sur SQLite en mémoire. Dans
le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Tester du code qui utilise le bundle

Réglez `store: memory` et une horloge à vous, et donnez à chaque propriété un `token_provider` qui rend un jeton fixe :
la copie lit alors un client HTTP *mock* nommé dans `http_client`, et les chiffres restent en mémoire jusqu'à la fin du
processus.
