<!-- phil-dev source-sha256=f2e5869e7b4d53f369c1e6c884f35b1cb4e56e283c1856ed96cc41ec0572f697 -->
# Points d'extension

Ce qu'une application implémente, configure, remplace ou utilise.

## Ports

Chacun est un alias que l'application fait pointer vers un service à elle.

| Port | Fourni | Ce que fait celui de l'application |
|---|---|---|
| `UserProvisioner` | `StatelessUserProvisioner` | Crée et retrouve les comptes ; voir [Approvisionnement](provisioning.md) |
| `ReturnToPolicy` | `DeclaredOriginsReturnToPolicy` | Une autre règle pour l'aboutissement d'une connexion ; retourne null pour écarter |
| `ReplayStore` | `CacheReplayStore` | Garde ailleurs les `jti` acceptés ; `claim()` reste atomique entre les serveurs |
| `ReplayFloor` | `CacheReplayFloor`, avec `back_channel_logout.cold_start_floor` | Garde le plancher à côté d'une réserve de rejeu à elle ; `floor()` enregistre un nouveau plancher quand la réserve a été vidée |
| `RefreshOutcomes` | `EncryptedRefreshOutcomes` | Partage ailleurs les résultats de renouvellement ; le résultat contient des jetons, il ne doit donc pas être stocké en clair ; `publish()` répond si le magasin l'a gardé |

## Événements

Ils sont distribués par le répartiteur d'événements de l'application. Ils ne portent que des identifiants : sujet,
identifiant de session du fournisseur, noms de niveaux.

| Événement | Quand |
|---|---|
| `UserSignedIn` | Une connexion a abouti, avec son `actor` quand quelqu'un agit pour l'utilisateur |
| `ProviderSessionEnded` | Un jeton de déconnexion a été accepté |
| `LocalSessionEnded` | Une session locale a été invalidée, avec sa `LocalSessionEndReason` : `ProviderLogout`, `LifetimeExceeded`, `AssuranceNotReached`, `ReplayFloor` ou `DelegationRefused` |
| `ElevationRequested` | Le navigateur a été renvoyé chercher un niveau |
| `ElevationRefused` | Le fournisseur ne l'a pas atteint |
| `TokensRefreshed` | Le fournisseur a remplacé les jetons |
| `RefreshTokenRejected` | Le fournisseur a refusé le jeton de renouvellement |
| `ReturnToDiscarded` | Un `return_to` a été refusé |

L'événement `OidcAuthorizationRequestEvent` de Symfony reste disponible pour calculer d'autres paramètres à chaque
requête.

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `claims` | Ce qui parvient à l'approvisionneur |
| `authorization_params` | Les paramètres supplémentaires de chaque requête d'autorisation |
| `elevation.levels` | L'échelle d'assurance |
| `elevation.required_level` | Le niveau que doivent atteindre toute connexion, SAML comprise, et toute session du fournisseur OpenID Connect |
| `delegation.enabled` | Si quelqu'un peut se connecter au nom d'un utilisateur ; voir [Agir pour quelqu'un d'autre](delegation.md) |
| `session.start_claim` | La revendication qui date une session chez le fournisseur |
| `back_channel_logout.ended_session_ttl` | Combien de temps une session terminée est retenue |
| `back_channel_logout.cold_start_floor` | Le plancher de la réserve de rejeu, et un instant à lui |
| `return_to.origins` | Où une connexion peut aboutir |
| `paths` | Chaque route et page d'arrivée |
| `saml.verified_email_from` | Les fournisseurs d'identité SAML dont les adresses parviennent à l'approvisionneur |

## Services

| Service | Comment une application l'utilise |
|---|---|
| `security.authenticator.oidc_login.token_refresher.<firewall>` | Le service de renouvellement de Symfony, pour forcer un renouvellement |
| `OIDC_ASSURANCE:<level>` | L'attribut de `AssuranceVoter`, dans `#[IsGranted]` ou `is_granted()` |
| `phil_identity_client.saml_accounts` | Le `SamlAccounts` de `phil/saml-sp-bundle` sur l'approvisionneur, avec `saml.enabled` ; voir [Comptes SAML](saml.md) |
