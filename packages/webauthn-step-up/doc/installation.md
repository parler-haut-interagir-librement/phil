# Installation

```sh
composer require phil/webauthn-step-up
```

The package needs PHP 8.5 or later, `phil/webauthn` with `ext-mbstring`, `ext-openssl` and `ext-sodium`, and a PSR-20
clock, such as `symfony/clock`. Its Symfony side needs `symfony/security-core` and `symfony/http-foundation` 8.2, which
it requires. `Symfony\LockedStore` needs `symfony/lock`, and `Cache\CacheStore` a PSR-6 pool from `psr/cache` 3, such as
`symfony/cache`: the package suggests both.

## The services

`StepUp` takes five things:

| Argument | What to give |
|---|---|
| `RelyingParty` | The relying party identifier the passkeys were registered under, the origins of the site's pages, and the seconds a person has to answer (300 by default). |
| `Contract\CredentialSource` | The application's passkeys: a small class over its own table. |
| `Contract\ChallengeStore` | Where a challenge waits for its answer: `Symfony\SessionStore` in a Symfony application; `Cache\CacheStore` under `Symfony\LockedStore` for an API without session, or when servers share the sessions without locking them, with a `Contract\StoreScope`, as [Symfony's sudo mode](symfony.md) shows. |
| `Contract\ConfirmationStore` | Where confirmations are kept: the same `SessionStore`. |
| `Psr\Clock\ClockInterface` | The clock. |

In a Symfony application, with autowiring:

```yaml
services:
    Phil\WebauthnStepUp\RelyingParty:
        arguments:
            $id: 'example.com'
            $origins: ['https://example.com']

    Phil\WebauthnStepUp\Symfony\SessionStore: ~
    Phil\WebauthnStepUp\Contract\ChallengeStore: '@Phil\WebauthnStepUp\Symfony\SessionStore'
    Phil\WebauthnStepUp\Contract\ConfirmationStore: '@Phil\WebauthnStepUp\Symfony\SessionStore'
    Phil\WebauthnStepUp\Contract\CredentialSource: '@App\Security\PasskeySource'

    Phil\WebauthnStepUp\StepUp: ~
    Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter: ~
```

The relying party identifier is the one the passkeys were registered under: a passkey made for `example.com` answers
on `https://example.com` and on its subdomains, never elsewhere. Each origin is checked when the service is built.

## The passkeys

The application implements `Contract\CredentialSource` over the table where it keeps its passkeys:

```php
use Phil\Webauthn\PublicKey;
use Phil\WebauthnStepUp\Contract\CredentialSource;
use Phil\WebauthnStepUp\StoredCredential;

final readonly class PasskeySource implements CredentialSource
{
    public function credentialsOf(string $user): array
    {
        return array_map(
            static fn (Passkey $passkey): StoredCredential => new StoredCredential(
                $passkey->credentialId,                      // raw bytes
                PublicKey::fromCose($passkey->publicKey),    // or PublicKey::fromSpki()
                $passkey->signCount,                         // 0 when the application keeps none
                $passkey->userHandle,                        // null when unknown
                $passkey->backupEligible,                    // the flag BE, null when unknown
            ),
            $this->passkeys->findByUser($user),
        );
    }

    public function recordUse(string $user, string $credentialId, int $signCount): void
    {
        $this->passkeys->recordUse($user, $credentialId, $signCount);
    }
}
```

Every argument is required, so that none is forgotten in silence. The backup eligibility is the flag BE of the
authenticator data at registration: keep it with each passkey. It never changes: given, a passkey that answers with
another one is refused. Null says that the application does not know it, and it is not checked: see
[Upgrading](upgrading.md#a-passkey-registered-without-it).

`PublicKey::fromCose()` reads the COSE key that most WebAuthn libraries keep from the attested credential data;
`PublicKey::fromSpki()` reads what the browser's `AuthenticatorAttestationResponse.getPublicKey()` gives. The user
identifier is whatever the application uses for the person, Symfony's user identifier on the Symfony side.
