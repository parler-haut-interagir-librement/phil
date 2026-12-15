<!-- phil-dev source-sha256=516dc36b27234c9ff5ef7d0bd01645fe040efcfcb0dde9e3cff45692340c0926 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/short-link-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Accepte `phil/redirects-bundle` 0.2, la version mineure qu'ouvre sa branche principale, en plus de la 0.1.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Les dépendances de développement prennent `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43), et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/translation-contracts` 3.8).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- La liste des liens courts lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une
  valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première page au lieu de répondre 400.

### Sécurité

- Exige `phil/redirects-bundle` 0.1.2-alpha, qui entre en conflit avec un EasyAdmin exposé à GHSA-f7rw-7wx5-3c54 ; les
  versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `PhilShortLinkBundle` et sa configuration `phil_short_link` : les domaines des liens courts, un par locale au besoin,
  l'accueil de leur racine, les codes, les cibles, la limite de débit, les codes QR, l'administration, les motifs des
  visiteurs et l'analytique.
- `SqidCodec`, des identifiants au format Sqids avec un alphabet, une longueur minimale et une liste de blocage
  configurables, un décodage borné et une vérification canonique, avec une cible de fuzz ; `CodeGenerator`, des codes
  de nombres aléatoires ; `DefaultBlocklist`.
- `ShortLink`, ses `LinkTerms` et son `LinkState` : un code, une cible, un statut de redirection, une politique de
  requête, un libellé, une locale, un début, une fin, un nombre maximal de visites, un compte des visites de personnes
  et un compte des visites de machines (`robotVisits()`, la colonne `robot_visits`), sans aucune donnée de visiteur.
- `VisitorClass` et le port `VisitorClassifier`, avec `KnownVisitorClassifier` : chaque visite reconnue comme une
  personne, un robot, un préchargement (`Sec-Purpose`, `Purpose`, `X-Purpose`, `X-Moz`) ou l'aperçu de lien d'un
  service de messagerie, à partir de motifs connus du `User-Agent` qu'étend la configuration `visitors`, bornée, avec
  une cible de fuzz et un banc d'essai ; seule la classe est gardée, sur `ShortLinkVisit`, et seules les personnes
  comptent dans les visites d'un lien et son maximum.
- `ShortLinks` et `ShortLinkDraft` : la création, la modification, l'activation et le retrait par les mêmes
  vérifications — des cibles absolues lues par phil/url, des hôtes permis, aucun lien vers un domaine court, une
  vérification facultative par phil/safe-http, des codes tirés ou choisis, des locales avec un domaine, et une limite
  de débit par auteur.
- `ShortLinkResolver` sur le résolveur de phil/redirects-bundle, et `ShortLinkListener`, qui répond aux domaines des
  liens courts avant le routage par une redirection, un `404` ou un `410`, compte chaque visite de façon atomique, et
  prévient les `VisitRecorder` après la réponse.
- `DoctrineShortLinkRepository`, son compte atomique d'une visite, et ses tests sur SQLite, MySQL et PostgreSQL.
- L'administration — liste, recherche, formulaire, activation, retrait, codes QR en SVG et en PNG — en anglais et en
  français, avec les noms de classe de la trousse PHIL UX, et `ShortLinkType`.
- `RateLimiterCreationThrottle`, `SafeHttpTargetCheck` et `AnalyticsVisitRecorder`, qui compte les visites des
  personnes.
- La recette Flex dans `recipe/0.1`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
