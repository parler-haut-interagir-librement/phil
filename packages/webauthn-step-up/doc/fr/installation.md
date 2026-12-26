<!-- phil-dev source-sha256=096bae72a7c9b50af317e8e7714cf9064b6a73557f46470af8bb13072c3a917a -->
# Installation

```sh
composer require phil/webauthn-step-up
```

Le paquet exige PHP 8.5 ou une version plus récente, `phil/webauthn` avec `ext-mbstring`, `ext-openssl` et `ext-sodium`,
et une horloge PSR-20, comme `symfony/clock`. Son côté Symfony a besoin de `symfony/security-core` et de
`symfony/http-foundation` 8.2, qu'il exige. `Symfony\LockedStore` demande `symfony/lock`, et `Cache\CacheStore` un pool
PSR-6 de `psr/cache` 3, comme `symfony/cache` : le paquet suggère les deux.

## Les services

`StepUp` reçoit cinq choses :

| Argument | Quoi donner |
|---|---|
| `RelyingParty` | L'identifiant de partie de confiance sous lequel les clés d'accès ont été enregistrées, les origines des pages du site, et les secondes qu'une personne a pour répondre (300 par défaut). |
| `Contract\CredentialSource` | Les clés d'accès de l'application : une petite classe sur sa propre table. |
| `Contract\ChallengeStore` | Où un défi attend sa réponse : `Symfony\SessionStore` dans une application Symfony ; `Cache\CacheStore` sous `Symfony\LockedStore` pour une API sans session, ou quand les serveurs partagent les sessions sans les verrouiller, avec un `Contract\StoreScope`, comme le montre [le mode sudo de Symfony](symfony.md). |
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

Chaque argument est obligatoire, pour qu'aucun ne soit oublié sans bruit. La possibilité d'être sauvegardée est
l'indicateur BE des données d'authentificateur à l'inscription : gardez-la avec chaque clé d'accès. Elle ne change
jamais : donnée, une clé d'accès qui répond avec une autre est refusée. Nulle, elle dit que l'application ne la connaît
pas, et elle n'est pas vérifiée : voir [Mise à niveau](upgrading.md#une-clé-daccès-inscrite-sans-elle).

`PublicKey::fromCose()` lit la clé COSE que la plupart des bibliothèques WebAuthn gardent des données de justificatif
attesté ; `PublicKey::fromSpki()` lit ce que donne `AuthenticatorAttestationResponse.getPublicKey()` du navigateur.
L'identifiant de la personne est celui qu'emploie l'application, l'identifiant d'utilisateur de Symfony du côté
Symfony.
