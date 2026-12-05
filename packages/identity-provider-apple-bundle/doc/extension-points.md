# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Sign the client secret with a key kept in a KMS or an HSM | Implement `Application\Contract\TeamKeyInterface` and name it in `team_key_service` |
| Act on a notification of Apple's | Listen to `Application\Event\AppleNotificationReceived` |
| Call Apple through another transport | Set `http_client` to a Symfony HTTP client service; phil/safe-http still wraps it |
| Decide how an identity is linked | Configure phil/identity-provider-bundle's module `external`: `register` and `link_verified_email` |

## The team's key

```php
namespace Phil\IdentityProviderAppleBundle\Application\Contract;

interface TeamKeyInterface
{
    /** The ES256 signature of the input, R then S on 32 bytes each, as JWS carries it. */
    public function sign(string $input): string;
}
```

`PemTeamKey`, the default, reads the PEM of the `.p8` file from `team_key` at each signature. A key that never leaves a
KMS or an HSM — one that signs ECDSA on the P-256 curve with SHA-256 — is an implementation of its own. Most key stores
give a DER signature; `Application\Es256Signature::fromDer()` turns it into the form the interface returns:

```php
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\Es256Signature;

final readonly class KmsTeamKey implements TeamKeyInterface
{
    public function __construct(private KmsClient $kms, private string $keyArn)
    {
    }

    public function sign(string $input): string
    {
        $der = $this->kms->sign($this->keyArn, hash('sha256', $input, true), 'ECDSA_SHA_256');

        return Es256Signature::fromDer($der);
    }
}
```

```yaml
phil_identity_provider_apple:
    team_key_service: App\Identity\KmsTeamKey
```

A key that cannot sign throws `Application\Exception\TeamKeyUnusable`; the sign-in is then refused with
`external.failed`, and the cause logged.

## The event

`AppleNotificationReceived` is dispatched once per notification of a known type, after the receiver closed the sessions
and removed the link. It carries identifiers only:

| Property | Holds |
|---|---|
| `type` | The `NotificationType` |
| `accountId` | The identifier of the linked account; null when the Apple ID is linked to none |
| `sessionsClosed` | The sessions closed |
| `unlinked` | Whether the link of the Apple ID was removed |
| `notificationId` | The notification's stable identifier, a SHA-256 of Apple's issuer and of its identifier, the same on every delivery |

A delivery that failed halfway — a listener that threw, a mark not saved — is given back and acted on again when Apple
retries, so a listener may see a notification twice. A listener that must act once tells deliveries apart by
`notificationId`.

```php
use Phil\IdentityProviderAppleBundle\Application\Event\AppleNotificationReceived;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class StopRelayMail
{
    public function __invoke(AppleNotificationReceived $event): void
    {
        if (NotificationType::EmailDisabled === $event->type && null !== $event->accountId) {
            // stop the account's mail until email-enabled
        }
    }
}
```

## The transport

`http_client` names a Symfony HTTP client service the package calls Apple through. phil/safe-http wraps it whatever
it is: addresses checked, private networks refused, no redirect, 5 seconds of silence and 10 in all, 1 MiB at most.
