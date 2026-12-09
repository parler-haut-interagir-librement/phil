<!-- phil-dev source-sha256=34eac90fb20786bc6f6a046daffa286f8484056e79c3aa468889a9c4b9096958 -->
# Installation

```sh
composer require phil/webauthn-step-up
```

Le paquet exige PHP 8.5 ou une version plus récente, `phil/webauthn` avec `ext-mbstring`, `ext-openssl` et
`ext-sodium`, et une horloge PSR-20, comme `symfony/clock`. Son côté Symfony a besoin de `symfony/security-core` et de
`symfony/http-foundation` 8.2, qu'il exige. `Symfony\LockedStore` demande `symfony/lock`, qu'il suggère.

## Les services

`StepUp` reçoit cinq choses :

| Argument | Quoi donner |
|---|---|
| `RelyingParty` | L'identifiant de partie de confiance sous lequel les clés d'accès ont été enregistrées, les origines des pages du site, et les secondes qu'une personne a pour répondre (300 par défaut). |
| `Contract\CredentialSource` | Les clés d'accès de l'application : une petite classe sur sa propre table. |
| `Contract\ChallengeStore` | Où un défi attend sa réponse : `Symfony\SessionStore` dans une application Symfony. |
| `Contract\ConfirmationStore` | Où les confirmations sont gardées : le même `SessionStore`. |
| `Psr\Clock\ClockInterface` | L'horloge. |

Dans une application Symfony, avec le câblage automatique :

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

L'identifiant de partie de confiance est celui sous lequel les clés d'accès ont été enregistrées : une clé faite pour
`example.com` répond sur `https://example.com` et ses sous-domaines, jamais ailleurs. Chaque origine est vérifiée à la
construction du service.

## Les clés d'accès

L'application implémente `Contract\CredentialSource` sur la table où elle garde ses clés d'accès :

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
                $passkey->signCount,
                $passkey->userHandle,                        // null when unknown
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

`PublicKey::fromCose()` lit la clé COSE que la plupart des bibliothèques WebAuthn gardent des données de justificatif
attesté ; `PublicKey::fromSpki()` lit ce que donne `AuthenticatorAttestationResponse.getPublicKey()` du navigateur.
L'identifiant de la personne est celui qu'emploie l'application, l'identifiant d'utilisateur de Symfony du côté
Symfony.
