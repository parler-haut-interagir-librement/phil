<!-- phil-dev source-sha256=c2cd679b1ad458c3a81bc1dbd2199a6f1f206be69402553539aa7f7f3f127ead -->

# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau : elle lit les services que la configuration
enregistre et la recette Flex. La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec
deux sites et un `MockHttpClient` : les fichiers de clé, le 404 de toute autre clé ou de tout autre hôte, la file
remplie par les événements de `phil/publishing` et envoyée après la réponse, une commande et un message. Dans le
monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Tester une application qui publie des pages

La recette éteint le bundle en `test` : aucun test n'envoie. Pour vérifier qu'une page est annoncée, allumez-le avec
un `MockHttpClient` comme client et lisez les requêtes qu'il a reçues :

```yaml
# config/packages/test/phil_indexnow.yaml
phil_indexnow:
    enabled: true
    sites:
        - { host: example.org, key: 0123456789abcdef }
    http_client: test.indexnow_client

services:
    test.indexnow_client:
        class: Symfony\Component\HttpClient\MockHttpClient
        public: true
```
