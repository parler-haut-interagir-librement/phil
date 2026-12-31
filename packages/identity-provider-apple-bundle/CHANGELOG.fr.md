<!-- phil-dev source-sha256=a0d660ebcba494e036713ced3339305af8715bd6abe5af7a917d706a5c12a9a4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-apple-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Sécurité

- Exige `phil/identity-provider-bundle` 0.10.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

## 0.2.1-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Exige `phil/identity-provider-bundle` 0.9.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne
  sont plus acceptées.

## 0.2.0-alpha - 2026-12-26

### Modifié

- **Rupture.** `AppleRedirect` porte le `state` de la connexion, et `AppleProvider::start()` rend un `ExternalStart`,
  comme `phil/identity-provider-bundle` 0.9 le demande.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.
- Exige `phil/identity-provider-bundle` 0.9.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.4-alpha - 2026-12-22

### Sécurité

- Exige `phil/identity-provider-bundle` 0.8.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.1.3-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `InvalidNotification` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs du
  domaine d'un seul `catch`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `web-token/jwt-library` 4.3.1 ou plus récente, comme `phil/identity-provider-bundle` déjà : la version de
  sécurité 4.3.1 est celle avec laquelle le paquet est testé, et les versions 4.2 ne sont plus acceptées.
- Exige `phil/identity-provider-bundle` 0.8.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.1.2-alpha - 2026-12-16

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

## 0.1.1-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/identity-provider-bundle` 0.6.0-alpha, publiée en même temps que cette version ; les versions antérieures
  ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- La connexion avec Apple comme fournisseur fédéré du module `external` de phil/identity-provider-bundle : `AppleProvider`
  et `AppleSignIn`, le flux du code d'autorisation sur `OidcDiscovery`, `OidcClient` et `OidcIdToken` de Symfony, avec
  un état et un *nonce* de 256 bits, la réponse par `POST` (`form_post`), et aucun jeton gardé.
- La tentative gardée dans un pool de cache sous le SHA-256 de son état, liée au navigateur par le cookie
  `__Host-phil_idp_apple` (`Secure`, `HttpOnly`, `SameSite=None`) dont elle garde le SHA-256, et prise une seule fois.
- `ClientSecret` : le secret client, un JWT que l'équipe signe ES256 à chaque requête, valide cinq minutes, envoyé
  `client_secret_post` ; `TeamKeyInterface`, `PemTeamKey`, qui lit le `.p8` dans les secrets de Symfony à chaque
  signature, et `Es256Signature`, qui transforme une signature DER en R et S de JWS. Un `team_key` contenant
  `PRIVATE KEY` est refusé à la compilation du conteneur ; `team_key_service` nomme une clé gardée dans un KMS ou un HSM.
- `AppleKeys` et `AppleTokenVerifier` : les clés d'Apple lues à `https://appleid.apple.com/auth/keys`, gardées une heure
  dans un pool PSR-6, relues au plus une fois par minute pour une clé inconnue, servies jusqu'à un jour tant qu'Apple ne
  peut être lu, avec un avertissement au journal, puis refusées, la lecture retentée une minute plus tard ; jetons
  vérifiés `RS256` seulement, un `kid` exigé, 16 Kio et 16 niveaux de JSON au plus.
- `AppleClaims` : l'adresse lue dans le jeton d'identité seulement, vérifiée quand `email_verified` et qu'Apple en est
  l'autorité — le relais privé, `icloud.com`, `me.com`, `mac.com` — ; le nom du champ `user` de la première réponse, lu
  une fois le jeton vérifié, 4 Kio au plus, nettoyé et coupé à 200 caractères.
- La réception des notifications de serveur à serveur d'Apple : `NotificationReader`, `NotificationReceiver`,
  `ReplayGuard`, `LinkedSessions` et `NotificationController` (`200`, `400`, `503`, `404` tant que désactivé) ;
  `consent-revoked` ferme les sessions du compte lié, la liaison retirée sur option, `account-deleted` — ou `account-delete`,
  l'orthographe de la documentation d'Apple avant sa correction — les ferme et retire la liaison sauf configuration
  contraire, `email-disabled` et `email-enabled` sont seulement diffusés ; `AppleNotificationReceived` ne porte que des
  identifiants. `notifications.audiences`, l'App ID principal sur lequel le point d'entrée est inscrit, est exigé quand
  le récepteur est activé ; `event_time` est lu en secondes, ou en millisecondes au-delà de l'an 5138, Apple ayant
  envoyé les deux. Le corps est lu par `RequestBody::read()` de
  phil/safe-http : un `Content-Length` au-delà de 20 Kio est refusé avant qu'un octet soit lu, et le flux est lu jusqu'à
  un octet au-delà de 20 Kio et pas plus loin.
- `SafeHttpTransport`, `SafeHttpResponse` et `ReadChunk` : le contrat du client HTTP de Symfony sur phil/safe-http.
- La configuration `phil_identity_provider_apple`, la route des notifications, la recette Flex, la cible de fuzz
  `apple-claims` et la documentation dans `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Sécurité

- Requiert `web-token/jwt-library` 4.2.10 ou plus récente en 4.2, ou 4.3.1 ou plus récente, qui corrigent trois avis :
  ECDH-SS ne lit plus une clé privée RSA d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512,
  RSA-OAEP et RSA1_5 ne coûtent plus des secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités
  à nouveau pour chaque destinataire ; les versions antérieures, et la 4.3.0, ne sont plus acceptées.
