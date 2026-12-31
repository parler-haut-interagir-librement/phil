<!-- phil-dev source-sha256=b2b295e61ff7c09124178cbe93b480ac573e1189574be7976f207fb881a1e2f7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/short-link-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.3.0-alpha - 2026-12-29

### Ajouté

- `ShortLink::revision()` et `ShortLinkDraft::$revision`, qui reconnaissent un brouillon plus ancien que le lien.

### Corrigé

- Le formulaire d'un lien court ouvert avant le changement d'une autre personne n'annule plus ce changement, par exemple
  en réactivant un lien coupé : il est refusé, avec un message. Un gabarit à vous qui remplace `admin/form.html.twig`
  saute les champs cachés et garde `form_end()`.

## 0.2.0-alpha - 2026-12-26

### Modifié

- **Rupture.** La liste des liens écrit un simple tableau, marqué `data-slot="table"`, sans les classes `isTable…` que
  `phil/ux-css` 0.9 n'a plus.
- **Rupture.** Les champs, l'avis et la pagination de l'administration sont marqués par les `data-slot` du kit,
  `field`, `alert`, `pagination` et leurs parties, sans les classes `isField…`, `isAlert…` et `isPagination…`, que
  `phil/ux-css` 0.9 n'a plus. Les styles d'un site qui lisent une de ces classes lisent plutôt le `data-slot`.
- Suggère `phil/ux-css`, et le refuse avant la 0.9 quand il est installé.
- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Les dépendances de développement acceptent `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.5.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/analytics-bundle` avant la 0.4.1-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/redirects-bundle` 0.2.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.5-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/analytics-bundle` 0.4, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- La liste des liens est lue pour l'affichage seulement : un changement fait à un lien de
  `ShortLinkRepository::page()` n'est pas enregistré.
- Un test tient la liste des liens à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les
  dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/redirects-bundle` 0.2.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/analytics-bundle` 0.3, la version mineure publiée le 2026-12-16, et
  aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/form`, `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le
  paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form`
  `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/redirects-bundle` 0.2.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Accepte `phil/redirects-bundle` 0.2, la version mineure qu'ouvre sa branche principale, en plus de la 0.1.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/safe-http` 0.5, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/serializer` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer` `CVE-2026-149609`
  (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/redirects-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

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
