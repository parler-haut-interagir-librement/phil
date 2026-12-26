<!-- phil-dev source-sha256=33fe4a87d946bee61a9e618cd3c0dba949a162945591149b6afd1a5a644570e4 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau et sans réseau : les autres serveurs répondent par le
`MockHttpClient` de Symfony, leurs hôtes fixés à des adresses publiques, les bases sont en SQLite en mémoire, et les
clés RSA des tests sont faites une fois par processus. La lecture des signatures RFC 9421 est vérifiée avec le vecteur
de la section 4.3 de la RFC. Dans le monodépôt, Infection tient cette suite à 100 % des mutants couverts.

La suite fonctionnelle, sous `tests/Functional`, démarre deux applications entières sur `http://localhost`, qui se
suivent, se répondent, annoncent, changent de clé et partent ; leurs requêtes vont d'un noyau à l'autre sans prise
réseau.

La suite d'intégration, sous `tests/Integration`, refait sur de vrais serveurs ce que la suite unitaire demande aux
stockages, chacun sauté sans sa variable :

| Variable | Serveur |
|---|---|
| `PHIL_TEST_MYSQL_URL` | MySQL |
| `PHIL_TEST_MARIADB_URL` | MariaDB |
| `PHIL_TEST_POSTGRESQL_URL` | PostgreSQL |

`phil-dev services up` démarre MySQL et PostgreSQL. Aucun test ne parle encore à un serveur du Fediverse.

## Fuzzing

Cinq analyseurs lisent ce qu'envoient des inconnus, et sont fuzzés par `phil-dev fuzz` à partir des graines de
`tests/Fuzz/corpus` :

| Cible | Ce qu'elle vérifie |
|---|---|
| `activitypub-signature-header` | Un en-tête `Signature` refusé, ou lu avec une clé, une signature et des en-têtes signés en minuscules, jamais vides. |
| `activitypub-message-signature` | Les en-têtes `Signature-Input` et `Signature` de la RFC 9421 refusés, ou lus et réécrits à l'identique. |
| `activitypub-activity` | Un corps refusé par `InvalidDocument`, ou lu comme une activité dont l'identifiant et l'acteur sont des adresses https. |
| `activitypub-note` | Un texte refusé par `InvalidDocument`, ou lu sur le serveur de son auteur, ses mentions étant des adresses https. |
| `activitypub-remote-actor` | Un acteur refusé par `InvalidDocument`, ou lu comme celui de son adresse, dont la clé est la sienne. |

## Dans une application

Réglez `delivery: memory` et `store: memory` : les livraisons sont gardées dans
`InMemoryDeliveryQueue::$deliveries` au lieu de partir, et tout, sauf les clés du `KeyRing`, est vidé
entre les requêtes par `kernel.reset`.
