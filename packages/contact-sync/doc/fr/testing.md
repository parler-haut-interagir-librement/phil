<!-- phil-dev source-sha256=958fde4d57b12459c86013ccc6b2bf782cce41be9a48933cd6f5520408e80abb -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans réseau : les réponses du serveur viennent du `MockHttpClient` de
Symfony, d'après celles de la RFC 6578 et de la RFC 6352 et celles que donnent les serveurs connus, une réponse
tronquée, un jeton expiré, une écriture répondue sans étiquette d'entité. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

## Cibles de fuzz

| Cible | Lit |
|---|---|
| `contact-sync-vcard` | Des vCards que personne n'a écrites : une lecture ou `UnreadableVCard`, jamais une autre exception ni un avertissement ; une fiche réécrite puis relue garde les mêmes lignes. |
| `contact-sync-answers` | Des réponses WebDAV que personne n'a écrites, comme rapport de synchronisation et rapport multiget : une page, des fiches ou `CardDavError`, et chaque chemin lu reste dans le carnet. |

```sh
vendor/bin/phil-dev fuzz contact-sync-vcard contact-sync-answers --budget=60
```

Leurs graines sont dans `tests/Fuzz/corpus/<target>`.
