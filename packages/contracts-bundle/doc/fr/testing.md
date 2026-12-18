<!-- phil-dev source-sha256=487126b7ca582f25cb75438fb5a57601aa42e4ac4a24297735bb872bd342dd81 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit un contrat de son brouillon à son certificat et lance
la commande quotidienne. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `contract-signing-token` lit n'importe quels octets comme le jeton d'un lien de signature : refusé, ou
relu tel quel, 43 caractères base64url. La cible de fuzz `contract-template-html` remplit n'importe quel corps HTML avec
n'importe quelle valeur : le document contient exactement les `<` du corps.
