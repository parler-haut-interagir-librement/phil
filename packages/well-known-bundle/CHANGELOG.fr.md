<!-- phil-dev source-sha256=4fa3ec696438abdd7d15c4a207c4b2e68150f4c074b4516c379f97df880f4012 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/well-known-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Le `security.txt` qui reçoit une date `expires` déjà passée est refusé à l'heure du `Clock::get()` de Symfony, et non
  plus de celle du système : un test qui fige l'horloge fige aussi la vérification. `symfony/clock` est requis.

### Sécurité

- `WebFingerDescriptor` refuse les propriétés dont la clé n'est pas un URI sans nommer son sujet, le plus souvent un
  compte, `acct:name@host`, dans le message, qui peut atteindre un journal.

## 0.1.1-alpha - 2026-11-24

`/.well-known/gpc.json`, servi tant que phil/privacy-bundle est enregistré. Voir
[gpc.json](doc/fr/documents.md#gpcjson).

### Ajouté

- `gpc.json` (W3C, Global Privacy Control) : la section `gpc`, active par défaut, avec `last_update`, une date complète
  RFC 3339 vérifiée à la construction du conteneur ; `{"gpc":true,"lastUpdate":"…"}` en `application/json` avec CORS,
  servi une fois `last_update` donné et seulement tant que le noyau enregistre phil/privacy-bundle, qui respecte le
  signal, détecté parmi les `kernel.bundles` sans l'exiger. `GpcSupport` et `WellKnownServices::PRIVACY_BUNDLE`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilWellKnownBundle` et la configuration `phil_well_known` : `cache_max_age` et une section par document, chacune
  désactivée jusqu'à ce qu'on l'active. Une valeur qu'un document ne pourrait pas servir est refusée à la construction
  du conteneur.
- `WellKnownController` : chaque document servi par un seul contrôleur, avec `X-Robots-Tag: noindex` ; une réponse
  réussie qui ne règle aucun cache qui lui soit propre est `public` pendant `cache_max_age` secondes, porte un `ETag` et
  répond `304` à une requête qui le détient.
- `WellKnownRouteLoader` et `config/routes.php` : une route exacte par document, `GET` et `HEAD`, sans état, rechargée
  quand les documents changent.
- `WellKnownDocument`, `#[AsWellKnownDocument]` et l'étiquette `phil_well_known.document`, avec un `path` sous
  `/.well-known/` ou absolu et une `route` facultative ; `WellKnownPass` refuse un mauvais chemin, un chemin ou une
  route servis deux fois, et une classe qui n'est pas un document. `WellKnownPath` vérifie les chemins.
- `security.txt` (RFC 9116) : `SecurityTxt`, avec `Contact` et `Expires` requis, `Encryption`, `Acknowledgments`,
  `Preferred-Languages`, `Canonical`, `Policy` et `Hiring`, chaque valeur vérifiée selon son champ ; un `Expires` passé
  refusé à la construction du conteneur. `SecurityTxtSigner`, le port d'une signature OpenPGP en clair.
  `SecurityTxtExpiryCheck`, enregistré auprès de phil/monitoring-bundle : sa vérification de santé `security_txt` est
  dégradée à partir de `security_txt.expiry_warning_days` jours avant `Expires`, 30 par défaut, et en panne une fois la
  date passée.
- `change-password` : un `302` vers une route, avec ses paramètres, ou vers une URL `https://` ou un chemin.
- WebFinger (RFC 7033) : `WebFingerQuery`, lue de la chaîne de requête brute avec son `rel` répété, et bornée ;
  `WebFingerResource`, les URI `acct:` et `https:` ; `WebFingerDescriptor` et `WebFingerLink`, écrits en JRD ;
  `WebFingerResolver`, autoconfiguré après le `StaticWebFingerResolver` de `webfinger.resources` ; `WebFinger`, qui
  fusionne les descripteurs et filtre les liens. `400` pour une mauvaise requête, `404` avec un corps vide pour une
  ressource qu'aucun résolveur ne connaît ; CORS sur chaque réponse. Une cible de fuzz pour le lecteur de requêtes.
- NodeInfo 2.1 : `NodeInfo`, `NodeInfoSoftware` et `NodeInfoUsage`, les protocoles et les services du schéma 2.1 ;
  `NodeInfoProvider` et `ConfiguredNodeInfoProvider` ; le document de découverte à `/.well-known/nodeinfo` et le
  document à `nodeinfo.path`.
- `did.json` pour `did:web`, tiré de la configuration ou d'un fichier JSON, servi en `application/did+json` ou
  `application/did+ld+json` ; `did-configuration.json` avec des DID liés en JWT ou en JSON-LD, tirés de la
  configuration ou de fichiers ; `atproto-did`, le DID du site ou le DID de chaque hôte ; `Did`, qui vérifie la
  syntaxe.
- `apple-app-site-association` et `assetlinks.json`, tirés des applications Android avec leurs empreintes et de
  déclarations.
- `documents` : des documents fixes de la configuration, tirés d'une chaîne ou d'un fichier, avec leur type de média et
  CORS.
- `InvalidValue` et `WellKnownException`.
- `WebFingerBench` : une requête WebFinger parmi 1 000 comptes, une requête pour un compte inconnu, et un document fixe.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
