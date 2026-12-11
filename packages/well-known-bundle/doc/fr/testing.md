<!-- phil-dev source-sha256=674f62aeac4a3a5083eeaea42e0aef88a9b9b8a44057c0f4f4100cddc9f9c34a -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `WellKnownPath` | Les noms, les chemins absolus, les noms de route, les bornes, chaque chemin refusé |
| `SecurityTxt` | Chaque champ et son ordre, les champs obligatoires, chaque valeur refusée, les dates `Expires` et les jours qui manquent au calendrier |
| `WebFingerQuery`, `WebFingerResource` | `acct:`, `https:` et les autres schémas, la normalisation, les `rel` répétés, les bornes, chaque requête refusée |
| `WebFingerDescriptor`, `WebFingerLink`, `WebFinger`, `StaticWebFingerResolver` | Le JRD écrit, la fusion, le filtrage par relation, les résolveurs dans l'ordre |
| `NodeInfo`, `NodeInfoSoftware`, `NodeInfoUsage`, `ConfiguredNodeInfoProvider` | Le document 2.1, les objets vides, chaque valeur refusée |
| `Did` | Les DID, les méthodes, les bornes |
| Les documents | Les corps, les types de média, CORS, les redirections, la signature, les hôtes, `400` et `404` |
| `WellKnownController` | Les en-têtes de cache, `ETag` et `304`, le cache propre à un document, les erreurs et les redirections, un document inconnu |
| `WellKnownRouteLoader` | Les routes, les méthodes, les valeurs par défaut, la ressource de cache, le type |
| `PhilWellKnownBundle`, `WellKnownServices`, `WellKnownPass` | Les valeurs par défaut, chaque document, les fichiers, chaque configuration, fichier et étiquette refusés |
| `SecurityTxtExpiryCheck` | En service, dégradée dès l'avertissement, hors service dès `Expires`, les jours arrondis vers le haut, la date en UTC, l'avertissement refusé, son enregistrement |
| Une application entière | Chaque document servi avec ses en-têtes, `304` et `HEAD`, les corps, le signataire, WebFinger avec un résolveur, `change-password`, `405`, chaque adresse en `404` quand son document est désactivé, et l'expiration parmi les vérifications de phil/monitoring-bundle |

```sh
vendor/bin/phpunit packages/well-known-bundle/tests
```

## Fuzzing

Chaque cible lance `InvalidValue` sur ce qu'elle refuse, et rien d'autre :

| Cible | Ce qu'elle reçoit | Ce qui tient quand elle ne refuse pas |
|---|---|---|
| `webfinger-query` | Du texte lu comme une requête WebFinger | La ressource se relit en la même URI |
| `mta-sts-policy` | Un mode, un `max_age` et des motifs MX, un par ligne | Le fichier tient exactement les lignes de sa politique, chacune terminée par CRLF, et se relit en lui-même |
| `security-txt-comments` | Des commentaires de `security.txt`, séparés par NUL | Chaque commentaire est écrit sur sa ligne après un `#`, et aucun n'ajoute de ligne, de champ ni de caractère qui peut terminer une ligne |
| `tdmrep-rules` | Des règles de `tdmrep.json`, une par ligne : `1` ou `0`, un emplacement, une politique | Le fichier tient exactement les règles données, dans leur ordre ; chaque emplacement est un chemin ASCII dont le seul `$` le termine, donné une fois ; une politique est une URL `https://` à côté d'une réserve |

Depuis la racine du monodépôt :

```sh
PHIL_DEV_PACKAGES=well-known-bundle composer fuzz
```

## Bancs d'essai

`WebFingerBench` sert, par le contrôleur, une requête WebFinger parmi 1 000 comptes, un compte inconnu et un document
fixe :

```sh
composer bench -- packages/well-known-bundle/tests/Benchmark
```
