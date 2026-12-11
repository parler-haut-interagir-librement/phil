<!-- phil-dev source-sha256=da6cc54438f993c51d869e3869a917010ea2bc8449728ca6a88c8490a056aea7 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans réseau : l'adaptateur Discord répond par le `MockHttpClient` de
symfony/http-client, et les annonces passent par le vrai transport Discord de symfony/notifier, si bien que les tests
lisent le corps que Discord recevrait. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## La cible de fuzz

`chat-community-discord` donne n'importe quelle entrée à chaque lecteur de `DiscordPayloads` : chacun la lit ou la
refuse par `UnexpectedResponse`, rien d'autre. Son corpus, un membre, un widget et un événement, est sous
`tests/Fuzz/corpus`.

```sh
composer fuzz -- chat-community-discord
```
