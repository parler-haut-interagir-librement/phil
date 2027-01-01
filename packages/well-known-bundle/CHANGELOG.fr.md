<!-- phil-dev source-sha256=a57adcc44892c26cb65d02969e6feb7d8ea7d3647eba809149f363a873995ddc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/well-known-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Les dépendances de développement prennent `phil/monitoring-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `/.well-known/tdmrep.json` (TDMRep du W3C, rapport final du 2024-05-10), désactivé par défaut : la section `tdmrep`
  liste les règles du site dans leur ordre, chacune un motif de chemin, si elle réserve la fouille de textes et de
  données des chemins correspondants, entraînement d'IA compris, et l'URL `https://` de la politique TDM sous laquelle
  la fouille peut faire l'objet d'une licence. Un emplacement qui n'est pas un motif de chemin, une politique qui n'est
  pas une URL `https://` ou qui accompagne une règle qui ne réserve rien, et deux règles d'un même emplacement font
  échouer la construction du conteneur (`TdmRep`, `TdmRepRule`).
- La cible de fuzz `tdmrep-rules` : les règles sont refusées, ou écrites en un tableau JSON qui tient exactement les
  règles données.

### Modifié

- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.3-alpha - 2026-12-11

### Ajouté

- Les cibles de fuzz `mta-sts-policy` et `security-txt-comments` : une `MtaStsPolicy` est refusée, ou écrite en un
  fichier qui tient exactement ses lignes et se relit en lui-même ; les commentaires de `security.txt` sont refusés, ou
  écrits chacun sur sa ligne, sans ajouter de ligne ni de champ.

### Sécurité

- Un commentaire de `security.txt` refuse aussi les caractères de contrôle C1, dont NEL (U+0085), et les séparateurs de
  ligne et de paragraphe (U+2028, U+2029) : certains lecteurs y voient la fin d'une ligne, après laquelle un commentaire
  pourrait écrire un champ à lui.

## 0.1.2-alpha - 2026-12-08

### Ajouté

- `security.txt` écrit les dix champs du registre de l'IANA des champs de security.txt : `CSAF`, des URL `https://`
  d'un `provider-metadata.json` (OASIS CSAF 2.0), et `Bug-Bounty`, `True` ou `False`, après ceux de la RFC 9116, à
  partir des options `csaf` et `bug_bounty`. `SecurityTxt::FIELDS` les énumère ; un test échoue quand le registre
  tient un champ que le bundle n'écrit pas.
- `security_txt.comments` : des lignes écrites en premier, chacune après un `#`, avant la signature quand le fichier
  est signé ; un commentaire qui contient un caractère de contrôle, ou qui n'est pas en UTF-8, est refusé.
- `mta-sts.txt` (RFC 8461) : la section `mta_sts`, désactivée par défaut, avec `mode` (`testing` par défaut), `mx` et
  `max_age`, vérifiés à la construction du conteneur ; `MtaStsPolicy`.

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
