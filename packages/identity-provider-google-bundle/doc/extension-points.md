# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the held accounts elsewhere | Implement `Application\Contract\SubjectHolds` and alias it, or point `risc.holds_pool` at a durable PSR-6 pool |
| Act on a security event | Listen to `Application\Event\SecurityEventReceived` |
| Call Google through another transport | Set `http_client` to a Symfony HTTP client service; phil/safe-http still wraps it |
| Receive the security events of another provider | Build a `SecurityEventReceiver` with its own `TransmitterSettings` and verifier, and route a `RiscController` to it |
| Decide how an identity is linked | Configure phil/identity-provider-bundle's module `external`: `register` and `link_verified_email` |

## The held accounts

```php
namespace Phil\IdentityProviderGoogleBundle\Application\Contract;

interface SubjectHolds
{
    public function hold(string $provider, string $subject): void;

    public function release(string $provider, string $subject): void;

    public function isHeld(string $provider, string $subject): bool;
}
```

`CacheSubjectHolds` keeps them in a PSR-6 pool. An application with its own table aliases its implementation:

```yaml
services:
    App\Identity\DoctrineSubjectHolds: ~
    Phil\IdentityProviderGoogleBundle\Application\Contract\SubjectHolds: '@App\Identity\DoctrineSubjectHolds'
```

The store must be durable: a store that forgets lets a hijacked Google account sign in again. A hold or a release it
cannot write throws `Application\Exception\StateNotKept`: the token is then answered `503` and given back, so that
Google sends it again.

## The event

`SecurityEventReceived` is dispatched once per event of a security event token, after the receiver closed the sessions
and held or released the subject. It carries identifiers only:

| Property | Holds |
|---|---|
| `provider` | `google`, or the provider of another transmitter |
| `type` | The `SecurityEventType` |
| `accountId` | The identifier of the linked account; null when the subject is linked to none, or the event names no subject |
| `reason` | The `reason` of the event, such as `hijacking` or `bulk-account`; null without one |
| `sessionsClosed` | The sessions closed |
| `tokenId` | The token's stable identifier, a SHA-256 of its issuer and identifier, the same on every delivery |

A delivery that failed halfway — a hold not written, a listener that threw — is given back and acted on again when
Google retries, so a listener may see an event twice. A listener that must act once tells deliveries apart by
`tokenId` and `type`.

```php
use Phil\IdentityProviderGoogleBundle\Application\Event\SecurityEventReceived;
use Phil\IdentityProviderGoogleBundle\Domain\Risc\SecurityEventType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class AskForReview
{
    public function __invoke(SecurityEventReceived $event): void
    {
        if (SecurityEventType::AccountCredentialChangeRequired === $event->type && null !== $event->accountId) {
            // Flag the account for review; a heavy task goes to a Messenger message carrying the identifier.
        }
    }
}
```

## What stays closed

- The flow itself — the state, the nonce, PKCE, the checks of the ID token — is not configurable beyond the options of
  [Configuration](configuration.md): a weaker flow is not offered.
- The rule of the trusted address is fixed: an application that trusts more addresses would let a Google account take
  over an account it does not own.
- No token of Google is kept, and no refresh token is asked for.

## When Google's keys are served stale

`SigningKeysServedStale` is dispatched each time Google's keys could not be read again and the last copy was served
in their place, at most once a minute per set of keys while Google stays unreachable:

| Property | Holds |
|---|---|
| `keys` | `sign-in` for the keys of ID tokens, `risc` for those of security event tokens |
| `staleSince` | When the freshness Google gave the keys ended |
| `servedUntil` | The last moment the copy may be served, 24 hours later |

A listener can alert whoever runs the application before the 24 hours run out. A warning is logged at the same time.

## When a discovery document is served stale

`DiscoveryDocumentServedStale` is dispatched each time a discovery document of Google could not be read again and the
last copy was served in its place, at most once a minute per document while Google stays unreachable:

| Property | Holds |
|---|---|
| `document` | `sign-in` for Google's OpenID Connect discovery document, `risc` for the configuration document of Cross-Account Protection |
| `staleSince` | When its 24 hours of freshness ended |
| `servedUntil` | The last moment the copy may be served, 24 hours later |

A warning is logged at the same time.

