<!-- phil-dev source-sha256=124adf11eec52747bbcbe042849b3d19c862d892de554a2b40cd57a4a514e786 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/feed-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.8-alpha.

### Modifié

- Les dépendances de développement prennent `phil/content-bundle` 0.6, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/content-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.1.7-alpha - 2026-12-26

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.1.6-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/content-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/serializer` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-15

### Sécurité

- Un flux de contenus ne montre plus le corps HTML de ses contenus sans une décision de l'application (audit P-7) : le
  flux est public et gardé par les caches partagés, quoi que la page du contenu demande à ses lecteurs. La nouvelle
  clé `syndication` d'un flux de contenus vaut `summary` par défaut — le titre, le résumé, l'adresse et la date —,
  `full` pour ajouter le corps, ou l'identifiant d'un service qui implémente `SyndicationPolicy` et décide pour chaque
  contenu : `Excluded`, `Summary` ou `Full`. Un flux qui montrait les corps passe `syndication: full` pour les garder.
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.1.2-alpha - 2026-12-11

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Les prérequis de développement acceptent `phil/content-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les fils lisent leur chaîne de
  requête avec `#[MapQueryString]` et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- Un fil lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : `?page=1` et une valeur
  qui n'est pas un nombre entier (`?page=abc`, `?page=0`, `?page[]=2`) servent la première page au lieu de répondre 404,
  une page au-dessus de 1 000 se lit comme la 1 000e, et une page après la dernière répond toujours 404.

### Sécurité

- Exige `phil/publishing` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `FeedSource`, le port d'un fil : un nom, un canal lu sans les entrées, les entrées d'une page — au plus la limite, les
  plus récentes d'abord, une de plus signifiant une page plus ancienne — et les pages de `phil/publishing` qu'il liste.
- Les objets-valeurs d'un fil — `Channel`, `FeedItem`, `Author`, `Category`, `Attachment`, `FeedQuery`, `FeedPage`,
  `Feed`, `FeedLinks` — vérifiés à leur construction : UTF-8, textes bornés, un IRI absolu comme identifiant, langues
  BCP 47, 500 entrées au plus ; `InvalidFeed` sinon.
- Des rédacteurs Atom (RFC 4287), RSS 2.0 et JSON Feed 1.1 à partir du même fil, le XML par `XMLWriter` : le contenu
  HTML échappé, les dates en UTC — RFC 3339, RFC 822 pour RSS —, les pièces jointes, les catégories, les auteurs, les
  liens self et hub, les pages de la RFC 5005, et les caractères que le XML ne peut pas contenir retirés.
- `/feeds/{name}.{format}` et `?page=` : le type de média de chaque format, `X-Content-Type-Options: nosniff`, un `ETag`
  tiré de l'empreinte du fil, le dernier changement comme `Last-Modified`, une `304` avant que le fil soit écrit, les
  en-têtes de cache fixés par `phil_feed.cache`, et une `404` pour un fil, un format ou une page inconnus.
- `phil_feed_links()`, les `<link rel="alternate">` des fils d'une page, par nom et par format.
- Les annonces WebSub : sur `PagePublished` et `PageRetired`, un `AnnounceFeedUpdate` qui nomme le fil seul ; son
  handler avise chaque hub configuré par `phil/safe-http`, refuse pour de bon un hub privé et rend les autres échecs à
  Messenger. Désactivées sans hub.
- Les fils de contenus de `phil/content-bundle` sous `phil_feed.content` : les contenus publiés et indexables d'une
  sorte dans une locale, nommés par leur adresse ou par une URI `tag:`.
- La configuration `phil_feed` : `limit`, `formats`, `allow_localhost`, `cache`, `websub`, `content`.
- Une recette Flex dans `recipe/0.1`, une cible de fuzzing des rédacteurs, et la documentation dans `doc/`, un fichier
  par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
