<!-- phil-dev source-sha256=77c0eb0f929561708c3a8c6902b5c40d74ca812668528bc59160e1ef817d1b50 -->
# Référence

Chaque type public du paquet, avec son rôle.

## Domaine

| Type | Rôle |
|---|---|
| `Domain\Notification\NotificationType` | Les types des notifications d'Apple, et si chacun ferme les sessions. |
| `Domain\Notification\AppleNotification` | Une notification lue : son identifiant, son type — nul pour un type inconnu —, son sujet et l'heure de son événement. |
| `Domain\Exception\InvalidNotification` | Une notification refusée, une `Phil\Ddd\Exception\DomainError`. |

## Application

| Type | Rôle |
|---|---|
| `Application\AppleSettings` | Le Services ID, l'identifiant d'équipe, l'identifiant de clé, les portées, l'écart d'horloge et la durée d'une connexion ; le nom, le libellé, l'émetteur, les adresses et les domaines dont Apple est l'autorité. |
| `Application\AppleSignIn` | Le flux du code d'autorisation : `start()` donne l'adresse d'Apple et le cookie du navigateur, `finish()` l'identité. |
| `Application\AppleRedirect` | L'adresse vers laquelle `start()` envoie la personne, la valeur du cookie du navigateur et le `state`. |
| `Application\AppleClaims` | Les revendications d'un jeton d'identité vérifié, et le champ `user`, transposés en l'`ExternalIdentity` du bundle. |
| `Application\SignInAttempts`, `Application\SignInAttempt` | Les connexions en attente dans le pool de cache sous le SHA-256 de leur état, chacune prise une seule fois. |
| `Application\ClientSecret` | L'authentification client du client OpenID Connect de Symfony : un secret client signé ES256 à chaque requête, `client_secret_post`. |
| `Application\Es256Signature` | Une signature ECDSA DER transformée en R et S de JWS. |
| `Application\AppleKeys` | Les clés de signature d'Apple, en cache une heure, renouvelées au plus une fois par minute, servies jusqu'à un jour pendant une panne. |
| `Application\AppleTokenVerifier` | La signature d'un jeton qu'Apple a signé, vérifiée `RS256`, et ses revendications lues. |
| `Application\NotificationSettings` | Les audiences, l'âge et la dissociation des notifications. |
| `Application\NotificationReader` | Lit le corps d'une notification : signature, émetteur, audience, âge et événement. |
| `Application\NotificationReceiver` | Agit sur une notification : sessions fermées, liaison retirée, événement diffusé. |
| `Application\NotificationReceipt` | Ce qui est venu d'une notification : déjà reçue, sessions fermées, liaison retirée. |
| `Application\ReplayGuard` | Les notifications reçues, réservées sous verrou et marquées une fois traitées, dans un pool PSR-6 ; l'identifiant stable d'une notification. |
| `Application\LinkedSessions` | Le compte auquel un identifiant Apple est lié, la fermeture de ses sessions par le bundle, et le retrait de la liaison. |
| `Application\Contract\TeamKeyInterface` | Le port de la clé de l'équipe, qui signe le secret client. |
| `Application\Event\AppleNotificationReceived` | L'événement diffusé une fois par notification d'un type connu traitée. |
| `Application\Exception\TeamKeyUnusable` | La clé de l'équipe n'a pas pu signer. |
| `Application\Exception\KeysUnavailable` | Les clés d'Apple n'ont pas pu être lues, et aucun jeu de moins d'un jour n'est gardé. |
| `Application\Exception\InvalidAppleToken` | Un jeton qui n'est pas un jeton qu'Apple a signé. |
| `Application\Exception\StateNotKept` | Une notification qui n'a pas pu être marquée comme reçue. |

## Infrastructure

| Type | Rôle |
|---|---|
| `Infrastructure\Federation\AppleProvider` | L'`ExternalProvider` du bundle pour Apple, étiqueté `phil_identity_provider.external_provider` ; pose le cookie `__Host-phil_idp_apple`. |
| `Infrastructure\Signing\PemTeamKey` | La clé de l'équipe lue dans le PEM de son fichier `.p8` à chaque signature. |
| `Infrastructure\Http\NotificationController` | Le point d'entrée des notifications : `200`, `400`, `503`, ou `404` tant que désactivé. |
| `Infrastructure\Http\SafeHttpTransport` | Le contrat du client HTTP de Symfony sur phil/safe-http, pour les pièces OpenID Connect de Symfony et les clés d'Apple. |
| `Infrastructure\Http\SafeHttpResponse`, `Infrastructure\Http\ReadChunk` | Une réponse lue par phil/safe-http, et ses morceaux. |
| `Infrastructure\DependencyInjection\AppleServices` | Les services, d'après la configuration traitée. |
| `PhilIdentityProviderAppleBundle` | Le bundle : sa configuration `phil_identity_provider_apple` et ses services. |

## Routes

| Nom | Chemin | Méthode |
|---|---|---|
| `phil_identity_provider_apple_notifications` | `/notifications`, sous le préfixe du fichier de routes | `POST`, sans état |

La connexion utilise les routes `phil_identity_provider_external_start` et `phil_identity_provider_external_callback`
de phil/identity-provider-bundle, avec `apple` comme fournisseur.

## Services

| Service | Classe |
|---|---|
| `phil_identity_provider_apple.transport` | `SafeHttpTransport`, réinitialisé entre les requêtes |
| `phil_identity_provider_apple.discovery` | L'`OidcDiscovery` de Symfony pour Apple, réinitialisé entre les requêtes |
| `Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface` | Un alias de `PemTeamKey`, ou de `team_key_service` |
| `AppleSettings`, `AppleKeys`, `AppleTokenVerifier`, `AppleSignIn`, `AppleProvider`, `NotificationController` | Sous leur nom de classe |
| `NotificationSettings`, `NotificationReceiver` | Sous leur nom de classe, avec `notifications.enabled` |
