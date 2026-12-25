<!-- phil-dev source-sha256=05fc6c56cdd09ecdb6d4fdc3840535bf6570410c8bb2b8350b59431228805d86 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/lti` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.4-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.

## 0.3.3-alpha - 2026-12-22

### Corrigé

- Les jetons, les états de connexion, les nonces et l'écart permis à une note durent le temps prévu autour d'un
  changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Le jeton d'accès d'une plateforme ne va qu'aux origines des adresses que le lancement a données pour le service et à
  celle du point de terminaison des jetons : `AgsClient` et `NrpsClient` suivaient le `next` d'un en-tête `Link`, ou
  l'adresse d'un line item, vers n'importe quel autre hôte avec le jeton. Une telle adresse est maintenant refusée avec
  une `InvalidRequest`, avant qu'un jeton soit demandé ; `NrpsClient::members()` s'y arrête.

## 0.3.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-15

### Sécurité

- Un lancement est lié au navigateur qui a commencé sa connexion (audit P-11) : `LoginInitiator` fabrique une liaison
  au navigateur de 32 octets aléatoires à côté du `state` et du `nonce`, gardée dans `LoginState::$browserBinding`, que
  l'application donne au navigateur hors de l'adresse, par un témoin par exemple. `LaunchValidator::validate()` la prend
  en troisième argument et refuse, avant de lire le jeton, un lancement dont le navigateur ne tient aucune liaison, ou
  une autre : un lancement commencé par un attaquant dans son propre navigateur et envoyé depuis celui d'une autre
  personne ne connecte personne.
- `AgsService` refuse une note datée de plus de `$maxClockSkew` secondes après l'horloge de la plateforme, 300 par
  défaut (`DEFAULT_MAX_CLOCK_SKEW`), par une `InvalidData` (audit P-53) : gardée, une telle note rendait toute
  correction de la note de l'apprenant plus ancienne qu'elle, jusqu'à ce moment.
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées.

### Modifié

- `LoginState` prend la liaison au navigateur en dernier argument, `LoginStates::take()` la prend après l'état et ne
  trouve que l'état enregistré avec elle, et `LaunchValidator::validate()` l'exige.
- `AgsService` prend une horloge PSR-20, après le magasin des notes, et les secondes de `$maxClockSkew`.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.2.4-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.2.3-alpha - 2026-12-08

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Exige `web-token/jwt-library` 4.3.1 ou plus récent, qui corrige trois avis : ECDH-SS ne lit plus une clé privée RSA
  d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512, RSA-OAEP et RSA1_5 ne coûtent plus des
  secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités de nouveau pour chaque destinataire ;
  les versions antérieures, 4.2 comprise, ne sont plus acceptées. `JwtSigner` n'appelle plus `JWSBuilder::create()`,
  obsolète depuis la 4.3.0. `RsaPrivateKey` et `RsaPublicKey` construisent et lisent leurs clés par une instance de
  `JWKFactory`, et non plus par ses méthodes statiques, obsolètes depuis la 4.3.0.
- Les messages de `ServiceFailed` venant de `SafeHttpServiceClient`, `SafeHttpKeySetSource` et `ServiceCall` montrent
  l'adresse d'un service ou d'un jeu de clés de la plateforme par sa seule origine, `/…` tenant lieu de son chemin, de
  sa requête et de son fragment, où une plateforme peut garder un locataire, un contexte ou un jeton. Exige `phil/url`
  0.1.6-alpha ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-01

### Sécurité

- Exige `web-token/jwt-library` 4.2.6 ou plus récent, qui corrige les avis publiés le 2026-10-30 et le 2026-11-08 : la
  longueur d'une étiquette AES-GCM, les tailles de clés de `dir`, de l'enveloppement de clés AES et de RSA, le minutage
  de RSA-OAEP et RSA1_5, le coût d'un jeton fabriqué, et les clés de déchiffrement dans les traces de pile ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`symfony/cache-contracts` 3.8, `symfony/service-contracts`
  3.8).

## 0.2.0-alpha - 2026-11-17

`ScoreStore::record()` répond s'il a gardé la note, `AgsService::lineItems()`
répond par une page, et `DeepLinkingResult` gagne sa clé et ses revendications.

### Ajouté

- `DeepLinkingResult::$key`, le nom définitif d'une réponse de liaison profonde — un SHA-256 de son client et de son
  nonce —, `DeepLinkingResult::key()`, qui le donne, `DeepLinkingResult::$claims`, les revendications vérifiées de la
  réponse, et `DeepLinkingResult::fromClaims()`, qui les relit sans le jeton, pour qu'une application qui les a gardées
  traite de nouveau une réponse après un échec.

### Modifié

- `ScoreStore::record()` compare le moment de la note à celui qui est gardé et écrit en une seule étape atomique, et
  répond s'il a gardé la note ; `AgsService::score()` répond par son résultat au lieu de lire d'abord la dernière note,
  pour que, de deux notes d'un même apprenant écrites en même temps, la plus récente reste. `InMemoryScoreStore` garde
  la note la plus récente ; un stockage propre à l'application implémente le nouveau contrat.
- `AgsService::lineItems()` répond par une page — `lineItems`, `limit` et `nextOffset` — comme le fait
  `NrpsService::page()` : on demande au stockage un élément de plus que la limite, 100 par défaut et 1 000 au plus, pour
  que la page suivante soit connue à toute taille, aussi sans limite et au-delà de 1 000.
- `DeepLinkingReturn::read()` construit son résultat par `DeepLinkingResult::fromClaims()` ; le constructeur de
  `DeepLinkingResult` reçoit la clé en premier et les revendications en dernier.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `Jwt`, `JwtSigner` et `JwtVerifier` : des jetons compacts lus avec une taille et une profondeur bornées avant
  qu'aucun autre lecteur les voie, les paramètres d'en-tête critiques et les charges utiles non encodées refusés ;
  signés et vérifiés par `web-token/jwt-library` avec `RS256` et l'identifiant de clé, par `RS256` seulement avec la
  clé que nomme leur `kid`, le jeu de clés relu une fois quand il lui manque ; `exp`, `iat` et `nbf` vérifiés par une
  horloge PSR-20 avec une tolérance et un âge maximal.
- `RsaPublicKey`, `RsaPrivateKey`, `KeySet`, le port `KeyStore` et `InMemoryKeyStore` : des JSON Web Keys de
  `web-token/jwt-library`, RSA de 2048 à 8192 bits avec un exposant impair d'au moins 3, lues depuis du PEM, chiffré ou
  non, ou depuis des JSON Web Keys, écrites dans des jeux de clés et dans une JSON Web Key privée ou son JSON pour un
  stockage qui les scelle, relues par `fromJson()`,
  nommées par leur empreinte RFC 7638 quand elles n'ont pas d'identifiant, générées pour une rotation ; les clés
  publiques retirées publiées à côté de la clé courante. Un *dump* d'une clé privée ne montre que son identifiant et sa
  moitié publique.
- Le port `KeySetSource`, `SafeHttpKeySetSource` sur `phil/safe-http` et `CachedKeySetSource` sur les contrats de cache
  de Symfony, dont le rafraîchissement est borné à une fois par minute par adresse.
- Les messages de LTI 1.3 : `LaunchMessage` lu à partir des revendications et réécrit, avec `MessageType`, `Roles` et
  les vocabulaires `ContextRole`, `InstitutionRole` et `SystemRole`, `Person`, `Context`, `ResourceLink`,
  `ToolPlatform`, `LaunchPresentation`, les revendications personnalisées, `AgsEndpoint`, `NrpsEndpoint` et
  `DeepLinkingSettings` ; `Launch` avec son émetteur, son client et chaque revendication ; `Claim`, les noms des
  revendications.
- L'outil : `LoginRequest` et `LoginInitiator`, qui répond à une connexion initiée par un tiers par une requête
  d'authentification, un `state` et un `nonce` mémorisés pour le lancement, et une cible sur l'origine de l'outil ;
  `LaunchValidator`, qui vérifie le lancement ; `DeepLinkingResponder`, qui signe les éléments de contenu choisis.
- La plateforme : `LaunchStarter`, `AuthenticationRequest` et `LaunchIssuer`, qui commencent un lancement et signent
  son `id_token` pour la personne connectée ; `DeepLinkingReturn` et `DeepLinkingResult` ; le point de terminaison de
  jetons `TokenEndpoint`, `AccessToken`, `IssuedToken`, le port `AccessTokens` et `ServiceGuard` ; `AgsService` avec les
  ports `LineItemStore` et `ScoreStore` ; `NrpsService` avec le port `Roster`.
- Deep Linking 2.0 : `ResourceLinkItem`, `LinkItem`, `FileItem`, `HtmlItem` et `ImageItem`, avec `Image` et
  `LineItemRequest`, lus par `ContentItems`.
- LTI Advantage pour l'outil : `AccessTokenProvider` (identifiants client par assertion JWT, RFC 7523, mis en cache),
  `AgsClient` avec `LineItem`, `Score`, `Result`, `ActivityProgress` et `GradingProgress`, `NrpsClient` avec `Member`,
  `MemberStatus` et `MembershipPage` ; `Scope`, les portées.
- Le port `ServiceClient` et `SafeHttpServiceClient`, qui envoie chaque appel authentifié — le point de terminaison de
  jetons, Assignment and Grade Services, Names and Role Provisioning Services — par `SafeHttpClient::send()` de
  `phil/safe-http` : HTTPS seulement, réseaux privés refusés, aucune redirection par défaut, les en-têtes gardés sur
  l'origine de l'adresse, la réponse bornée à 4 Mio par défaut ; `LinkHeader`, qui lit l'en-tête `Link` de la
  RFC 8288.
- Les ports `PlatformRegistrations`, `ToolRegistrations`, `LoginStates` et `Nonces`, et des adaptateurs en mémoire de
  chaque port.
- Des cibles de fuzz pour les jetons et les jeux de clés, les revendications d'un lancement et les éléments de contenu,
  et l'en-tête `Link`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
