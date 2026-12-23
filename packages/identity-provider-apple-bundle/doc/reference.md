# Reference

Every public type of the package, with its role.

## Domain

| Type | Role |
|---|---|
| `Domain\Notification\NotificationType` | The types of Apple's notifications, and whether each closes the sessions. |
| `Domain\Notification\AppleNotification` | A notification read: its identifier, its type — null for an unknown one —, its subject and the time of its event. |
| `Domain\Exception\InvalidNotification` | A notification refused, a `Phil\Ddd\Exception\DomainError`. |

## Application

| Type | Role |
|---|---|
| `Application\AppleSettings` | The Services ID, the team ID, the key ID, the scopes, the clock skew and the lifetime of a sign-in; Apple's name, label, issuer, addresses and authoritative domains. |
| `Application\AppleSignIn` | The authorization code flow: `start()` gives Apple's address and the browser cookie, `finish()` the identity. |
| `Application\AppleRedirect` | The address `start()` sends the person to, the value of the browser cookie and the state. |
| `Application\AppleClaims` | The claims of a verified ID token, and the `user` field, mapped to the bundle's `ExternalIdentity`. |
| `Application\SignInAttempts`, `Application\SignInAttempt` | The sign-ins waiting in the cache pool under the SHA-256 of their state, each taken once. |
| `Application\ClientSecret` | The client authentication of Symfony's OpenID Connect client: a client secret signed ES256 at each request, `client_secret_post`. |
| `Application\Es256Signature` | A DER ECDSA signature turned into JWS's R and S. |
| `Application\AppleKeys` | Apple's signing keys, cached an hour, rotated at most once a minute, served up to a day through an outage. |
| `Application\AppleTokenVerifier` | The signature of a token Apple signed, checked `RS256`, and its claims read. |
| `Application\NotificationSettings` | The audiences, the age and the unlinking of the notifications. |
| `Application\NotificationReader` | Reads a notification's body: signature, issuer, audience, age and event. |
| `Application\NotificationReceiver` | Acts on a notification: sessions closed, link removed, event dispatched. |
| `Application\NotificationReceipt` | What came of a notification: received before, sessions closed, link removed. |
| `Application\ReplayGuard` | The notifications received, reserved under a lock and marked once acted on, in a PSR-6 pool; the stable identifier of a notification. |
| `Application\LinkedSessions` | The account an Apple ID is linked to, the closing of its sessions through the bundle, and the removal of the link. |
| `Application\Contract\TeamKeyInterface` | The port of the team's key, which signs the client secret. |
| `Application\Event\AppleNotificationReceived` | The event dispatched once per notification of a known type acted on. |
| `Application\Exception\TeamKeyUnusable` | The team's key could not sign. |
| `Application\Exception\KeysUnavailable` | Apple's keys could not be read, and no set younger than a day is kept. |
| `Application\Exception\InvalidAppleToken` | A token that is not one Apple signed. |
| `Application\Exception\StateNotKept` | A notification that could not be marked as received. |

## Infrastructure

| Type | Role |
|---|---|
| `Infrastructure\Federation\AppleProvider` | The bundle's `ExternalProvider` for Apple, tagged `phil_identity_provider.external_provider`; sets the cookie `__Host-phil_idp_apple`. |
| `Infrastructure\Signing\PemTeamKey` | The team's key read from the PEM of its `.p8` file at each signature. |
| `Infrastructure\Http\NotificationController` | The endpoint of the notifications: `200`, `400`, `503`, or `404` while off. |
| `Infrastructure\Http\SafeHttpTransport` | Symfony's HTTP client contract over phil/safe-http, for Symfony's OpenID Connect pieces and Apple's keys. |
| `Infrastructure\Http\SafeHttpResponse`, `Infrastructure\Http\ReadChunk` | An answer read by phil/safe-http, and its chunks. |
| `Infrastructure\DependencyInjection\AppleServices` | The services, from the processed configuration. |
| `PhilIdentityProviderAppleBundle` | The bundle: its configuration `phil_identity_provider_apple` and its services. |

## Routes

| Name | Path | Method |
|---|---|---|
| `phil_identity_provider_apple_notifications` | `/notifications`, under the prefix of the routes file | `POST`, stateless |

The sign-in uses phil/identity-provider-bundle's routes `phil_identity_provider_external_start` and
`phil_identity_provider_external_callback`, with `apple` as the provider.

## Services

| Service | Class |
|---|---|
| `phil_identity_provider_apple.transport` | `SafeHttpTransport`, reset between requests |
| `phil_identity_provider_apple.discovery` | Symfony's `OidcDiscovery` of Apple, reset between requests |
| `Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface` | An alias of `PemTeamKey`, or of `team_key_service` |
| `AppleSettings`, `AppleKeys`, `AppleTokenVerifier`, `AppleSignIn`, `AppleProvider`, `NotificationController` | Under their class names |
| `NotificationSettings`, `NotificationReceiver` | Under their class names, with `notifications.enabled` |
