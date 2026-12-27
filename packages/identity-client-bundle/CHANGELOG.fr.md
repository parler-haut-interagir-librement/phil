<!-- phil-dev source-sha256=aeb03b842e66d564c72cee34a1a6abd56d8ed919e273db6bcc34305bc876448b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-client-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

### Sécurité

- **Rupture** : une connexion dont la revendication `act` (RFC 8693) nomme quelqu'un qui agit pour l'utilisateur est
  refusée par défaut, avant l'appel à l'approvisionneur, et journalisée comme avertissement. Elle était acceptée, et
  rien ne montrait que ce n'était pas l'utilisateur qui se connectait. La revendication est lue dans le jeton
  d'identité, et dans la réponse du point d'accès UserInfo quand les revendications en viennent. Activez
  `delegation.enabled` pour accepter ces connexions.
- Une session prend fin quand son jeton d'identité renouvelé nomme un autre acteur que celui qui s'est connecté.

### Ajouté

- `delegation.enabled` : accepte une connexion où quelqu'un agit pour l'utilisateur. Le journal dit alors qui s'est
  connecté au nom de qui, `UserSignedIn` gagne `actor`, et le jeton de sécurité garde `phil_identity_client_actor` et
  `phil_identity_client_actor_issuer`. Voir [Agir pour quelqu'un d'autre](doc/fr/delegation.md).
- `LocalSessionEndReason::DelegationRefused`.

### Corrigé

- Le défi de la RFC 9470 qu'un script reçoit à la place d'une redirection porte `Vary: Accept`, pour qu'un cache garde
  les deux réponses à part.

## 0.4.0-alpha - 2026-12-26

### Modifié

- **Rupture** : un niveau avec un `max_age` est jugé sur l'instant où le fournisseur dit avoir authentifié
  l'utilisateur. Une connexion sans `auth_time` ne l'atteint plus, ni une preuve que l'application demande elle-même.
  Chaque requête d'autorisation demande maintenant `auth_time`, dans le paramètre `claims`, quand un niveau a un
  `max_age` et que `elevation.max_age` n'est pas fixé.
- **Rupture** : avec `saml`, `elevation.required_level` s'applique aux connexions SAML : un contexte que l'échelle ne
  liste pas, ou sous le niveau, est refusé. Déclarez les contextes de vos fournisseurs d'identité dans
  `elevation.levels`.
- Avec `saml`, le plafond de session met fin aux sessions SAML aussi.
- Après un renouvellement des jetons dont la réponse s'est perdue, la session abandonne son jeton de renouvellement : il
  faut une nouvelle connexion une fois le jeton d'accès expiré, au lieu d'un nouvel essai.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- Les dépendances de développement prennent `phil/saml-sp` 0.3, et aucune version plus ancienne.

### Ajouté

- `back_channel_logout.ended_session_ttl` : combien de temps une session que le fournisseur a terminée est retenue.

### Sécurité

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.
- Refuse `phil/saml-sp-bundle` avant la 0.3, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- Un niveau avec un `max_age` était accordé sans authentification récente quand le fournisseur n'envoyait pas
  `auth_time` : la connexion elle-même tenait lieu de preuve, même quand le fournisseur y avait répondu en silence.
- Sans plafond de session, une session que le fournisseur avait terminée était acceptée de nouveau après un jour. Sa fin
  est maintenant retenue 30 jours, ou pendant `ended_session_ttl`.
- Un jeton de déconnexion dont la fin de session n'avait pas pu être enregistrée recevait une réponse favorable, puis un
  refus à la livraison suivante. La fin est maintenant enregistrée d'abord, et le jeton refusé sans prendre son `jti`
  quand la réserve ne l'a pas gardée.
- `elevation.required_level` et le plafond de session ne s'appliquaient pas aux connexions de `phil/saml-sp-bundle`.
- Un compte que `UserProvisioner::find()` ne trouve plus restait connecté quand un autre fournisseur d'utilisateurs de
  l'application acceptait la même classe.
- Un jeton de renouvellement pouvait être présenté deux fois après une réponse perdue, ce qu'un fournisseur prend pour
  un vol.
- Pendant une usurpation, `LocalSessionEnded` nommait la personne dont l'identité était prise, sans la session du
  fournisseur.

## 0.3.5-alpha - 2026-12-22

### Sécurité

- Refuse `phil/saml-sp-bundle` avant la 0.2 quand il est installé : la 0.2.0-alpha, publiée avec cette version, est une
  version de sécurité, qui n'accepte une demande de déconnexion SAML qu'une fois. Les dépendances de développement
  exigent cette version et `phil/saml-sp` 0.2, et aucune version antérieure.

## 0.3.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/cache`, `symfony/http-client`, `symfony/http-foundation`, `symfony/http-kernel`,
  `symfony/security-bundle`, `symfony/security-core` et `symfony/security-http` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/cache` `CVE-2026-149635` (élevé) et `CVE-2026-149637` (élevé) ; `symfony/http-client` `CVE-2026-151740`
  (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`,
  `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/security-bundle` `CVE-2026-149632` (élevé), `CVE-2026-149612` et `CVE-2026-149650` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http` `CVE-2026-149632` (élevé),
  `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.

## 0.3.3-alpha - 2026-12-08

### Sécurité

- Exige `web-token/jwt-library` 4.3.1 ou plus récent, qui corrige trois avis : ECDH-SS ne lit plus une clé privée RSA
  d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512, RSA-OAEP et RSA1_5 ne coûtent plus des
  secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités de nouveau pour chaque destinataire ;
  les versions antérieures, 4.2 comprise, ne sont plus acceptées.

## 0.3.2-alpha - 2026-12-01

### Sécurité

- Exige `web-token/jwt-library` 4.2.6 ou plus récent, qui corrige les avis publiés le 2026-10-30 et le 2026-11-08 : la
  longueur d'une étiquette AES-GCM, les tailles de clés de `dir`, de l'enveloppement de clés AES et de RSA, le temps de
  RSA-OAEP et de RSA1_5, le coût d'un jeton forgé, et les clés de déchiffrement dans les traces de pile ; les versions
  antérieures ne sont plus acceptées.

## 0.3.1-alpha - 2026-11-27

### Ajouté

- `saml`, désactivé par défaut : les connexions de `phil/saml-sp-bundle` remises au `UserProvisioner`, pour que les
  personnes connectées par le fournisseur d'identité SAML de leur organisation arrivent dans les mêmes comptes, créés à
  leur première connexion. `ProvisionedSamlAccounts`, le service `phil_identity_client.saml_accounts`, est nommé dans
  `phil_saml_sp.accounts` ; son sujet est `<key>|<identifier>`, son émetteur l'identifiant d'entité du fournisseur
  d'identité, et les champs de l'assertion deviennent des revendications aux noms d'OpenID Connect, filtrées par
  `claims`. Une adresse courriel n'atteint le provisionneur que depuis un fournisseur d'identité de
  `saml.verified_email_from`. Voir [Comptes SAML](doc/fr/saml.md).

## 0.3.0-alpha - 2026-11-24

Un niveau que chaque connexion doit atteindre, et un plancher de démarrage à froid du magasin de rejeu. Voir
[Authentification renforcée](doc/fr/step-up.md#le-niveau-exigé) et
[Déconnexion](doc/fr/logout.md#le-plancher-de-démarrage-à-froid).

### Ajouté

- `elevation.required_level`, le niveau d'assurance que chaque connexion et chaque session doivent atteindre : ses
  classes sont demandées dans les `acr_values` de chaque requête d'autorisation, une connexion dont l'`acr` ne
  l'atteint pas échoue avec `AssuranceLevelNotReachedException`, et une session sous ce niveau, comme une session
  commencée avant que l'exigence soit relevée, est terminée. `AssuranceLevels::required()`, `reachesRequired()` et
  `requestedClasses()` l'exposent.
- `back_channel_logout.cold_start_floor`, désactivé par défaut : le port `ReplayFloor` et `CacheReplayFloor`, une
  sentinelle sans expiration dans le bassin du magasin de rejeu. Un bassin trouvé sans elle a été vidé, et le plancher
  devient cet instant : un jeton de déconnexion dont l'`iat` précède le plancher est refusé avant que son `jti` soit
  cherché, et une session locale ouverte avant lui est terminée avec `SessionPredatesReplayFloorException`.
  `not_before` fixe un plancher à lui, comme un renouvellement de clés chez le fournisseur, en vigueur une fois
  atteint.
- `SessionRequirementsListener`, qui termine les sessions que le niveau exigé ou le plancher n'admettent plus, et les
  cas `AssuranceNotReached` et `ReplayFloor` de `LocalSessionEndReason`.
- Le jeton de sécurité consigne le moment où l'application a connecté l'utilisateur, sous
  `TokenAttribute::SIGNED_IN_AT`.

### Modifié

- `SignInListener` et `ReplayGuardedBackChannelLogout` reçoivent l'échelle d'assurance et le plancher de rejeu comme
  derniers arguments facultatifs.
- [Sécurité](doc/fr/security.md) dit que l'authentificateur `oidc_login` vérifie l'`iss` de la réponse d'autorisation
  (RFC 9207) contre l'attaque par confusion, et des tests fonctionnels le prouvent à travers le pare-feu du bundle :
  l'émetteur du fournisseur se connecte ; un autre émetteur, ou un `iss` absent d'un fournisseur qui annonce
  `authorization_response_iss_parameter_supported`, est refusé avant que le code soit échangé. Les tests fonctionnels
  vident le bassin `cache.security.discovery` quand ils démarrent leur noyau.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`phpbench/phpbench`
  1.7, `symfony/http-client-contracts` 3.8).

## 0.2.1-alpha - 2026-11-18

La garde contre le rejeu renouvelle son verrou avant d'écrire une réclamation. Voir
[Renouvellement des jetons](doc/fr/token-refresh.md#durée-de-vie-des-verrous).

### Sécurité

- `CacheReplayStore::claim()` renouvelle son verrou et vérifie qu'il est encore le sien avant d'écrire la réclamation,
  et refuse la réclamation sinon : une lecture du bassin qui durait plus que les cinq secondes du verrou laissait une
  autre requête prendre le verrou et réclamer le même identifiant, si bien qu'un même jeton de déconnexion pouvait être
  accepté deux fois. Un verrou qui ne peut être libéré est laissé à son expiration.

## 0.2.0-alpha - 2026-11-17

Un jeton de déconnexion dont le bassin n'a pas gardé la réclamation est refusé, et
`RefreshOutcomes::publish()` rend si le magasin a gardé le résultat.

### Ajouté

- `RefreshStatus::Pending` : une requête renouvelle les jetons, ou l'a fait et n'a pu partager le résultat ; les jetons
  restent tels quels, et le jeton de renouvellement n'est jamais présenté de nouveau.

### Modifié

- `RefreshOutcomes::publish()` rend un `bool` : un magasin propre à l'application répond s'il a gardé le résultat.

### Sécurité

- `CacheReplayStore::claim()` refuse une réclamation que le bassin n'a pas gardée, son `save()` répondant `false` : le
  jeton de déconnexion était accepté sans que son `jti` soit retenu, si bien qu'il pouvait être rejoué jusqu'à son
  expiration.
- `SerializedTokenRefreshListener` publie un résultat en attente avant d'appeler le fournisseur, et ne l'appelle pas
  quand le bassin ne garde pas ce résultat ; quand le résultat est ensuite perdu, le résultat en attente empêche les
  requêtes qui détiennent le jeton de renouvellement précédent de le présenter de nouveau. Une rotation dont le bassin
  n'avait pas gardé le résultat laissait ces requêtes présenter le jeton remplacé, ce à quoi un fournisseur qui détecte
  la réutilisation répond en révoquant toute la famille.

## 0.1.1-alpha - 2026-11-14

### Corrigé

- `SerializedTokenRefreshListener` distribue `TokensRefreshed` et `RefreshTokenRejected` une fois le résultat publié,
  appliqué à la session et le verrou libéré. Un abonné qui levait une exception laissait les jetons renouvelés non
  publiés, si bien qu'une requête détenant encore le jeton de renouvellement précédent le présentait de nouveau à un
  fournisseur qui l'avait déjà remplacé ; un abonné qui levait une `AuthenticationException` changeait aussi une
  rotation en fournisseur injoignable. L'exception d'un abonné atteint encore l'appelant, après coup.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `PhilIdentityClientBundle`, alias d'extension `phil_identity_client`, qui compose l'authentificateur `oidc_login`
  d'un pare-feu déclaré : émetteur, identifiant client, un secret client, une clé privée ou un client public, portées,
  revendications gardées, un algorithme de signature imposé, la revendication `sub` comme identifiant, PKCE avec
  `S256` ; une stratégie de fixation de session `none` refusée à la construction.
- `NativeAuthenticatorPass`, qui arrête la construction quand il manque un service natif de `oidc_login` sur lequel
  s'appuie le bundle, ou quand l'authentificateur du pare-feu n'utilise plus PKCE avec `S256` ou ne vérifie plus la
  signature du jeton d'identité.
- `UserProvisioner`, le port qui change une `VerifiedIdentity` en utilisateur de l'application, avec
  `StatelessUserProvisioner` par défaut et `IdentityUserProvider` comme fournisseur d'utilisateurs du pare-feu. Un
  `email` ou un `phone_number` que le fournisseur ne déclare pas vérifié est laissé hors de l'identité.
- Les jetons dont les fonctionnalités activées n'ont pas l'usage sont retirés de la session.
- `ReturnToPolicy` et `DeclaredOriginsReturnToPolicy` : un `return_to` local lu avec l'analyseur WHATWG, gardé dans la
  session, jamais envoyé au fournisseur, et écarté au profit de la page d'arrivée quand il est refusé.
- `ReplayGuardedBackChannelLogout`, sur le point d'accès natif, avec le port `ReplayStore` et `CacheReplayStore` :
  chaque `jti` accepté une fois, pendant 24 heures par défaut ; un jeton refusé journalisé sans son détail.
- `EndedSessionListener`, qui invalide la session locale d'une session terminée chez le fournisseur, et
  `SessionCapListener`, avec un plafond de 12 heures par défaut mesuré depuis le début de la session chez le
  fournisseur.
- `AssuranceLevels`, `AssuranceVoter` qui accorde `OIDC_ASSURANCE:<level>`, `acr_values` sur la requête
  d'autorisation, `ElevationAttempts` contre un fournisseur qui refuse, et `AssuranceChallengeListener` qui répond à un
  script par le défi de la RFC 9470.
- `SerializedTokenRefreshListener`, à la place de l'écouteur natif de renouvellement, avec le port `RefreshOutcomes` et
  `EncryptedRefreshOutcomes` : un renouvellement à la fois par jeton de renouvellement, les autres requêtes appliquant
  son résultat ; une famille révoquée invalide toute la session locale.
- Les événements `UserSignedIn`, `ProviderSessionEnded`, `LocalSessionEnded`, `ElevationRequested`,
  `ElevationRefused`, `TokensRefreshed`, `RefreshTokenRejected` et `ReturnToDiscarded`, qui portent des identifiants
  seulement.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
