<!-- phil-dev source-sha256=ecec5f7014cefe0b2df3961a68dee894c19ba63ea6ee1c8fc5403787f65cda9b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/browser-security-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.5-alpha.

### Corrigé

- La politique du contenu des utilisateurs montre d'office `audio/mp4`, `audio/flac` et `audio/aac` dans le navigateur,
  comme les autres types audio : ils étaient téléchargés.

## 0.3.4-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.3.3.
- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.

## 0.3.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/structured-data-bundle` 0.2, la version mineure publiée le 2026-12-18,
  et aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/security-http` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-http` `CVE-2026-149632` (élevé),
  `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/error-handler`, `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/error-handler` `CVE-2026-149630` ; `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.3.0-alpha - 2026-12-11

### Modifié

- `fetch_metadata.mode` vaut `enforce` par défaut : une requête qu'envoie un autre site hors d'une navigation par `GET`
  ou `HEAD` reçoit un `403` avant le pare-feu au lieu d'être journalisée et servie. `mode: observe` garde le
  comportement de la 0.2 ; les [notes de mise à niveau](UPGRADE.fr.md) donnent les étapes.

## 0.2.4-alpha - 2026-12-08

### Ajouté

- `fetch_metadata` : la politique d'isolation des ressources de Fetch Metadata, lue dans `Sec-Fetch-Site`,
  `Sec-Fetch-Mode` et `Sec-Fetch-Dest` avant le pare-feu. Une requête qu'envoie un autre site ne passe que comme
  navigation par `GET` ou `HEAD` hors de `<object>` et `<embed>` ; un formulaire envoyé, un *fetch* ou une ressource
  chargée depuis un autre site est refusé, un client sans ces en-têtes est laissé tranquille. `mode: observe`, la
  valeur par défaut, journalise chaque requête qu'elle refuserait et la sert ; `mode: enforce` répond `403`.
  `same_site` fait confiance aux autres sous-domaines, `exclude_paths` laisse certains chemins ouverts, et la
  redéfinition `fetch-metadata` la retire ou change son mode pour une route. `FetchMetadataPolicy`,
  `FetchMetadataMode`, `FetchMetadataListener`, `Protection::FetchMetadata`, et la page
  [Fetch Metadata](doc/fr/fetch-metadata.md) ; ASVS 3.5.3 et 3.5.8.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-01

### Modifié

- Les dépendances de développement exigent `phil/rate-limit-bundle` 0.2.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-11-27

### Ajouté

- `nonces` sur chaque politique, `true` par défaut : une politique déclarée avec `nonces: false` liste les hachages de
  la requête mais jamais ses nonces, une politique de transition pour les pages dont les gabarits écrivent encore du
  code en ligne pendant que le reste du site garde ses nonces. `PolicyDefinition::$nonces`,
  `HeaderBuilder::takesNonces()`, `ContentSecurityPolicyContext::noncesEnabled()`, et l'argument `$nonces` de
  `RequestState::sources()`.

### Modifié

- `ContentSecurityPolicyContext::nonce()`, `scriptNonce()`, `styleNonce()` et `sharedNonce()` rendent `?string` : nul
  quand chaque politique qu'envoie la réponse est déclarée avec `nonces: false`, et alors `csp_nonce()` donne nul,
  `csp_meta()` n'écrit rien, et `importmap()` et la page d'erreur HTML n'écrivent aucun attribut `nonce`.
  `ContentSecurityPolicyContext` reçoit le `HeaderBuilder` comme deuxième argument, facultatif. Sans politique
  déclarée avec `nonces: false`, chaque méthode rend encore un nonce.

## 0.2.1-alpha - 2026-11-25

### Ajouté

- `ContentSecurityPolicyContext::scriptNonce()` et `styleNonce()`, et
  `Infrastructure\ErrorHandler\ErrorPageNoncePass`, qui les remet à `HtmlErrorRenderer::setNonce()` du composant
  ErrorHandler : la page d'erreur HTML et la page d'exception portent les nonces de la réponse.
  `symfony/error-handler` ^8.2 rejoint `require`.

### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- La page d'erreur HTML du composant ErrorHandler écrivait son élément `<style>` sans nonce : sous une politique sans
  `'unsafe-inline'`, le navigateur le refusait, et un site qui assouplissait la politique pour montrer ses pages
  d'erreur l'assouplissait pour chaque page.
- L'étranglement des rapports comptait chaque client par le HMAC de son adresse sous le secret lui-même,
  `%kernel.secret%` par défaut, le même hachage que d'autres bundles gardaient pour la même adresse. `ReportReceiver`
  dérive sa clé par HKDF-SHA256 sous `phil_browser_security.report_throttle` (`ReportReceiver::USAGE`).

## 0.2.0-alpha - 2026-11-20

Les rapports vont à un chemin, ou à `public_origin`, jamais à l'hôte que nomme une requête ;
la politique par défaut refuse `<base>` et Strict-Transport-Security inclut les sous-domaines, comme le demande ASVS.

### Ajouté

- `public_origin` : l'adresse canonique du site, comme `https://example.com`, à laquelle vont les rapports de
  violations, lue par `phil/url` au démarrage du noyau ; `ReportEndpoint::OPTION` et `ReportEndpoint::origin()`.
- `phil/url` rejoint `require`.
- La [correspondance avec ASVS 5.0](doc/fr/asvs.md), et des tests de la politique par défaut envoyée en entier et de
  l'âge de Strict-Transport-Security.

### Modifié

- `report-uri` et `Reporting-Endpoints` nomment le chemin de la route, ou d'un chemin donné dans `reporting.uri`, que
  le navigateur résout par rapport à la page ; avec `public_origin`, le chemin y est ajouté. Un `reporting.uri` absolu
  est envoyé tel quel.
- `ReportEndpoint::uri()` ne reçoit aucune requête ; son constructeur reçoit l'origine et si `localhost` est accepté,
  en dernier et facultatif.
- La politique par défaut déclare `base-uri 'none'` au lieu de `'self'` : une page qui a besoin d'un élément `<base>`
  déclare `base-uri` dans sa propre politique.
- `https.strict_transport_security.include_subdomains` est vrai par défaut : l'en-tête dit `max-age=31536000;
  includeSubDomains`. Un site dont les sous-domaines ne sont pas tous servis en HTTPS le met à faux.

### Sécurité

- `report-uri` était construit sur l'en-tête `Host` de la requête : une requête qui nommait un autre hôte envoyait les
  rapports, avec les adresses des pages, à cet hôte, et pouvait laisser son nom dans une réponse en cache.

## 0.1.1-alpha - 2026-11-14

### Sécurité

- L'étranglement des rapports que construit le bundle réserve sous `lock.factory` quand il est défini, comme le fait
  FrameworkBundle, pour que deux corps d'un même client qui lisent la même fenêtre ne puissent plus franchir tous les
  deux sa dernière place.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Directive`, les directives de Content Security Policy Level 3 que déclare une politique, `InlineKind` et
  `Disposition`.
- `SourceSyntax` : la grammaire des valeurs de chaque directive — mots-clés, nonces, hachages, schémas, hôtes,
  indicateurs de bac à sable, politiques Trusted Types —, bornée à 1 024 octets, un mot-clé sans guillemets refusé
  avec un indice ; `InvalidPolicy`.
- `Policy` : les directives dans l'ordre de déclaration, `'none'` seul, une directive ajoutée à partir de
  `default-src` quand elle s'y replie, l'en-tête écrit une fois, et les nonces, hachages et directives de rapport d'une
  requête ajoutés à sa lecture.
- `Protection` et `ExternalRedirectAction` ; `ProtectionSyntax` : les valeurs de chaque protection, ce que veut dire y
  ajouter quelque chose et le texte de son en-tête.
- `PermissionsPolicy`, `ViolationReport` et son empreinte, `StoredReport`, et le port `ReportRepository`.
- `PolicyRegistry` et `PolicyDefinition` : des politiques nommées, `extends`, les hachages du code en ligne, Trusted
  Types, `'strict-dynamic'` et les rapports par politique ; `UnknownPolicy`.
- `PolicyOverride`, l'attribut `#[ContentSecurityPolicy]` et la valeur par défaut de route `_csp` : une autre
  politique nommée, des sources ajoutées, remplacées ou retirées, en rapport seulement ou appliquée, ou aucune
  politique.
- `ProtectionOverride`, l'attribut `#[BrowserSecurity]`, la valeur par défaut de route `_browser_security` et
  `BrowserSecurityContext` : les trois mêmes verbes pour chaque autre protection, par le nom de l'en-tête ou de la
  protection.
- `RequestState`, gardé dans les attributs de la requête principale : les redéfinitions de la politique et des
  protections, des nonces de 128 bits aléatoires créés à la première
  utilisation, les hachages, le nonce partagé avec les styles pour Turbo.
- `ContentSecurityPolicyContext` : les nonces, les hachages en ligne et les redéfinitions depuis le code.
- `HeaderBuilder` : `Content-Security-Policy`, `Content-Security-Policy-Report-Only` à côté, `report-uri`,
  `report-to` et `Reporting-Endpoints`.
- `SecurityHeaders` et `ResolvedHeaders` : `Permissions-Policy`, `Cross-Origin-Opener-Policy`,
  `Cross-Origin-Embedder-Policy` et la forme en rapport seulement de chacune, `Cross-Origin-Resource-Policy`,
  `Referrer-Policy`, `X-Content-Type-Options`, `X-Frame-Options` par chemin, `Strict-Transport-Security` en HTTPS
  seulement, `X-Permitted-Cross-Domain-Policies`, `Origin-Agent-Cluster`, `Integrity-Policy` et sa forme en rapport
  seulement.
- `ContentSecurityPolicyListener` sur `kernel.controller` et `kernel.response` : une réponse qui porte une politique la
  garde, une réponse dont la politique liste un nonce est rendue privée, les chemins du profileur sont laissés de côté.
- `SecurityHeadersListener` : une réponse garde les en-têtes qu'elle porte à moins qu'une redéfinition les nomme ;
  `ReportEndpoint`, l'adresse des rapports d'une réponse.
- `HttpsRedirectListener` : les requêtes en clair envoyées vers HTTPS, actif quand `kernel.debug` est désactivé.
- `CookieSigner` et `SignedCookiesListener` : les témoins nommés signés, un témoin dont la signature échoue retiré, le
  secret remplacé sans déconnecter tout le monde.
- `ExternalRedirectListener` : une redirection vers un hôte non permis refusée, envoyée vers un chemin du site ou
  journalisée, sa cible résolue par `Uri\WhatWg\Url`.
- `Clear-Site-Data` à la déconnexion sur chaque pare-feu, avec l'écouteur de `symfony/security-http`.
- `UserContentPolicy`, `#[UserContent]`, la valeur par défaut de route `_user_content` et `UserContentListener` : les
  en-têtes stricts d'un fichier que quelqu'un a téléversé — une politique en bac à sable qui lui est propre, celle en
  rapport seulement retirée, `nosniff`, un type `application/octet-stream` quand aucun n'est donné, `inline` seulement
  pour les types qui ne peuvent s'exécuter et `attachment` pour les autres, avec un nom de fichier sûr,
  `Cross-Origin-Resource-Policy`, `no-referrer`, et `X-Frame-Options: DENY` —, appliqués par route, par contrôleur ou
  par réponse avant les autres en-têtes.
- `ReportParser` pour `application/csp-report`, `application/reports+json` et `application/json`, les rapports de la
  politique et ceux des politiques d'origine croisée et d'intégrité, sur huit niveaux de profondeur,
  un nombre borné de rapports, des adresses sans identifiants, requête ni fragment, des échantillons de 40 caractères ;
  `InvalidReport`.
- `ReportReceiver` et `Receipt` : type de média, taille, étranglement sur une empreinte à clé de l'adresse, un rapport
  par empreinte et par corps, l'événement `ViolationReported` dans une fenêtre de dédoublonnage ; les ports
  `ReportThrottle`, `ReportDeduplicator` et `ClientAddressAnonymizer`.
- `ReportController` et la route `phil_csp_report`, `POST /_csp/report`, sans état.
- `RateLimiterThrottle` sur `symfony/rate-limiter`, `LimiterReportThrottle` sur le limiteur
  `phil_browser_security.report` de
  phil/rate-limit-bundle, le `RateLimitGuard` de phil/rate-limit, exigé, qui refuse une limite de débit sans son
  composant ou, à moins que `single_server` soit fixé, sur un bassin local à chaque serveur en `prod`,
  `CacheDeduplicator` sur un bassin PSR-6,
  `TruncatedClientAddress` sur `phil/ip-anonymizer`.
- `DbalReportRepository` sur la table `phil_csp_report`, avec sa capacité, `ReportTable`, `ReportSchemaListener` et la
  commande `phil:csp:purge-reports`.
- `CspExtension`, les fonctions Twig `csp_nonce()` et `csp_meta()`, et `NoncedImportMapRuntime`, le nonce sur les
  balises d'`importmap()`.
- `CspDataCollector` et son panneau du profileur.
- La configuration `phil_browser_security` : `enforce`, `report_only`, `policies`, `exclude_paths`, `importmap`,
  `reporting`, `headers`, `https`, `signed_cookies`, `external_redirects`, `clear_site_data`, `user_content` et
  `clock`.
- La cible de fuzz de l'analyseur de rapports et les bancs d'essai des en-têtes d'une réponse.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, et son miroir français, `README.fr.md` et
  `doc/fr/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
