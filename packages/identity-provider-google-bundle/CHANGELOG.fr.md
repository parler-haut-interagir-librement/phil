<!-- phil-dev source-sha256=34cfcc776cc097a7f5010553eb8fdb0dbb4799304e7e1d1249e464143dd5989d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-google-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Sécurité

- Exige `phil/identity-provider-bundle` 0.10.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

## 0.3.1-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Exige `phil/identity-provider-bundle` 0.9.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne
  sont plus acceptées.

## 0.3.0-alpha - 2026-12-26

### Modifié

- **Rupture.** `GoogleSignIn::start()` rend un `GoogleRedirect`, l'adresse et son `state`, et `GoogleProvider::start()`
  un `ExternalStart`, comme `phil/identity-provider-bundle` 0.9 le demande.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.
- Exige `phil/identity-provider-bundle` 0.9.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.4-alpha - 2026-12-22

### Sécurité

- Exige `phil/identity-provider-bundle` 0.8.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.2.3-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `InvalidSecurityEventToken` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs du
  domaine d'un seul `catch`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `web-token/jwt-library` 4.3.1 ou plus récente, comme `phil/identity-provider-bundle` déjà : la version de
  sécurité 4.3.1 est celle avec laquelle le paquet est testé, et les versions 4.2 ne sont plus acceptées.
- Exige `phil/identity-provider-bundle` 0.8.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/identity-provider-bundle` 0.7, `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le
  2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-client`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`,
  `symfony/security-core` et `symfony/security-http` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client`
  `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/identity-provider-bundle` 0.7.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/identity-provider-bundle` 0.6.0-alpha, publiée en même temps que cette version ; les versions antérieures
  ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-08

Le récepteur des événements de sécurité demande une fabrique de verrous, et
`ReplayGuard` et `SecurityEventReceived` changent.

### Ajouté

- `StaleSigningKeys`, le cache des clés de Google donné aux deux `OidcSignatureVerifier` de Symfony — celui de la
  connexion et celui des événements de sécurité — : chaque jeu de clés lu chez Google est gardé une seconde fois comme
  dernière copie, servie tant que Google ne peut être lu, au plus 24 heures après la fin de la fraîcheur que Google lui
  a donnée par `Cache-Control`, jamais au-delà. Une copie servie est mise en cache 60 secondes au plus, pour que Google
  soit essayé de nouveau une fois par minute, et la relecture pour un `kid` inconnu attend aussi cette minute. Chaque
  fois, un avertissement est journalisé et `SigningKeysServedStale` est distribué.
- L'option `risc.lock_factory`, `lock.factory` par défaut : la fabrique de verrous sous laquelle un jeton d'événement de
  sécurité est réservé.
- `SecurityEventReceived::$tokenId`, l'identifiant stable du jeton, un SHA-256 de son émetteur et de son identifiant,
  le même à chaque livraison, par lequel un écouteur qui doit agir une seule fois distingue les livraisons.
- `StateNotKept`, levée quand un magasin n'a pas écrit ce qu'un événement de sécurité lui demandait.
- symfony/lock et symfony/cache-contracts sont requis.

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Requiert `web-token/jwt-library` 4.2.10 ou plus récente en 4.2, ou 4.3.1 ou plus récente, qui corrigent trois avis :
  ECDH-SS ne lit plus une clé privée RSA d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512,
  RSA-OAEP et RSA1_5 ne coûtent plus des secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités
  à nouveau pour chaque destinataire ; les versions antérieures, et la 4.3.0, ne sont plus acceptées.
- `ReplayGuard` ne lit plus puis n'écrit plus la marque d'un jeton à part du travail : il réserve l'émetteur et
  l'identifiant du jeton sous un verrou du composant Lock de Symfony avant que le récepteur n'agisse, le marque une fois
  l'action faite, et le rend à tout échec — une mise en attente non écrite, un écouteur qui lève une exception, une
  marque que le pool refuse —, pour que deux livraisons simultanées d'un jeton n'agissent pas toutes deux, et qu'un
  jeton ne soit jamais acquitté quand ses effets n'ont pas été gardés. `remember()` est remplacé par `reserve()`,
  `complete()` et `release()`.
- `CacheSubjectHolds` lève `StateNotKept` quand le pool n'enregistre pas une mise en attente ou ne supprime pas une
  levée, au lieu d'ignorer la réponse de `save()` et de `deleteItem()` ; `RiscController` répond alors `503` avec
  `Retry-After: 60`, pour que Google renvoie le jeton, là où il répondait `202` sans que le compte détourné soit mis en
  attente.

- `RiscController` lit le jeton avec `RequestBody::read()` de phil/safe-http : un `Content-Length` au-delà de
  `SecurityEventTokenReader::MAX_LENGTH` est lu comme du texte, pour qu'une longueur trop grande pour un entier soit
  elle aussi refusée avant qu'un octet soit lu, et le corps est lu jusqu'à un octet au-delà de la limite, pas plus loin.
- La `JsonException` d'une réponse de Google qui n'est pas un objet JSON nomme son adresse par son origine seule, `/…`
  tenant lieu de son chemin, de sa requête et de son fragment. Requiert `phil/url` 0.1.6-alpha ; les versions
  antérieures ne sont plus acceptées.
- `StaleDiscoveryDocument` enveloppe le pool de cache des deux `OidcDiscovery` de Symfony — le document de découverte
  de Google et le document de configuration de la protection entre comptes — avec le même repli que
  `StaleSigningKeys` : une fois sa journée de fraîcheur finie, un document que Google ne peut plus servir — une panne,
  une coupure du réseau, un document que `OidcDiscovery` refuse — est remplacé par la dernière copie vérifiée et
  enregistrée, pour au plus 24 heures, mise en cache 60 secondes à la fois, son émetteur vérifié de nouveau à la
  lecture. Sans lui, la copie des clés ne servait à rien une fois illisible le document qui nomme leur adresse : chaque
  connexion échouait, et le point d'entrée des événements de sécurité répondait `503`. Chaque fois, un avertissement
  est journalisé et `DiscoveryDocumentServedStale` est distribué. `StaleSigningKeys` et `StaleDiscoveryDocument`
  partagent `KeptCopies`, qui ne garde plus une valeur que le calcul a demandé de ne pas enregistrer, et met en cache la
  copie qu'il sert même quand le calcul a demandé autre chose avant d'échouer.
- Exige `phil/identity-provider-bundle` 0.5.0-alpha, qui exige `web-token/jwt-library` 4.3.1 ou plus récent et lit les
  réponses des clés d'accès dans une limite de taille ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-01

### Ajouté

- La configuration `phil_identity_provider_google` : l'identifiant et le secret du client, les domaines Google
  Workspace acceptés, le profil, l'invite, la tolérance d'horloge, la durée de vie d'une connexion, le pool de cache, le
  client HTTP, l'horloge, et le récepteur des événements de sécurité — ses audiences, l'âge d'un jeton, les mises en
  attente et leur pool.
- `GoogleProvider`, le `ExternalProvider` de phil/identity-provider-bundle pour Google, et `GoogleSignIn` : le flux par
  code d'autorisation sur la découverte, le client de jetons, le vérificateur de signature et les vérifications de
  claims de Symfony Security, avec un état, un nonce et un défi PKCE (S256) gardés en session par `SignInAttempts` —
  cinq au plus, chacun pris une fois —, le paramètre `iss` vérifié, les portées `openid` et `email` seulement, aucun
  jeton de rafraîchissement ni aucun jeton gardé ; chaque refus est `external.failed`, sa cause journalisée sans jeton
  ni donnée de la personne.
- `GoogleClaims` : le sujet, l'adresse transmise comme vérifiée seulement quand Google en est l'autorité — une adresse
  `gmail.com`, ou un compte Workspace sur son propre domaine —, les domaines acceptés vérifiés sur `hd`, et le nom
  seulement avec `profile`.
- `SafeHttpTransport`, `SafeHttpResponse` et `ReadChunk` : le contrat du client HTTP de Symfony sur phil/safe-http,
  sans redirection, 1 Mio et 10 secondes au plus par réponse, et seulement les options qu'emploient les pièces OpenID
  Connect de Symfony.
- Le récepteur de la protection entre comptes (Cross-Account Protection) de Google et du Shared Signals Framework :
  `SecurityEventToken` et ses événements, lus dans des bornes ; `SecurityEventTokenReader`, qui vérifie la signature
  par les clés de l'émetteur, son émetteur, son audience et son âge ; `SecurityEventReceiver`, qui ferme les sessions
  du compte lié par les `Sessions` du bundle, met en attente comme détourné un compte Google désactivé jusqu'à ce qu'il
  soit réactivé, acquitte par `ReplayGuard` un jeton déjà reçu, et distribue `SecurityEventReceived` ;
  `TransmitterSettings`, avec `google()` ; `SubjectHolds` et `CacheSubjectHolds`.
- `RiscController` et sa route `phil_identity_provider_google_risc` : `202` une fois l'action faite, `400` avec le code
  d'erreur de la RFC 8935, `503` quand les clés ne peuvent être lues, `404` tant que le récepteur est éteint ; le corps
  est lu jusqu'à un octet au-delà de 16 Kio, pas plus loin, qu'un `Content-Length` ait été envoyé ou non.
- La recette Flex : le bundle, sa configuration et sa route, et `GOOGLE_CLIENT_ID`.
- La cible de fuzzing `google-claims`.
- La documentation dans `doc/` : installation, configuration, liaison des comptes, protection entre comptes, points
  d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
