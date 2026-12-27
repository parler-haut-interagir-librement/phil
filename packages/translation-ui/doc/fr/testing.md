<!-- phil-dev source-sha256=b09fcbe18b92a71712f9fa9d6b7406977f1c18bf6520ed7b13b7ac1a36cbbfa2 -->
# Tests

Le code est écrit, et ses tests restent à écrire : le paquet ne sort pas avant eux.

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécutera sans noyau, sans base de données et sans réseau.

Dans une application, testez d'abord votre `DocumentProvider` : `find()` doit rendre chaque contenu que `references()`
nomme, avec la même référence, et `null` pour la référence d'un autre fournisseur.
