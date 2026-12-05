<!-- phil-dev source-sha256=8fec79c9ab4d5c91bad4c3154441c6fd741c1e21c41defd90a55fd4c4bd73880 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Signer le secret client avec une clé gardée dans un KMS ou un HSM | Implémenter `Application\Contract\TeamKeyInterface` et la nommer dans `team_key_service` |
| Agir sur une notification d'Apple | Écouter `Application\Event\AppleNotificationReceived` |
| Appeler Apple par un autre transport | Donner à `http_client` un service de client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Décider comment une identité est liée | Configurer le module `external` de phil/identity-provider-bundle : `register` et `link_verified_email` |

## La clé de l'équipe

```php
namespace Phil\IdentityProviderAppleBundle\Application\Contract;

interface TeamKeyInterface
{
    /** The ES256 signature of the input, R then S on 32 bytes each, as JWS carries it. */
    public function sign(string $input): string;
}
```

`PemTeamKey`, la valeur par défaut, lit le PEM du fichier `.p8` dans `team_key` à chaque signature. Une clé qui ne
quitte jamais un KMS ou un HSM — une clé qui signe ECDSA sur la courbe P-256 avec SHA-256 — est une implémentation à
part. La plupart des magasins de clés donnent une signature DER ; `Application\Es256Signature::fromDer()` la transforme
en la forme que l'interface rend :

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

Une clé qui ne peut pas signer lance `Application\Exception\TeamKeyUnusable` ; la connexion est alors refusée avec
`external.failed`, et la cause journalisée.

## L'événement

`AppleNotificationReceived` est diffusé une fois par notification d'un type connu, après que la réception a fermé les
sessions et retiré la liaison. Il ne porte que des identifiants :

| Propriété | Contient |
|---|---|
| `type` | Le `NotificationType` |
| `accountId` | L'identifiant du compte lié ; nul quand l'identifiant Apple n'est lié à aucun |
| `sessionsClosed` | Les sessions fermées |
| `unlinked` | Si la liaison de l'identifiant Apple a été retirée |
| `notificationId` | L'identifiant stable de la notification, un SHA-256 de l'émetteur d'Apple et de son identifiant, le même à chaque envoi |

Un envoi qui a échoué à mi-chemin — un écouteur qui a lancé une exception, une marque non enregistrée — est rendu et
traité de nouveau quand Apple réessaie : un écouteur peut donc voir une notification deux fois. Un écouteur qui doit
agir une seule fois distingue les envois par `notificationId`.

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

## Le transport

`http_client` nomme un service de client HTTP de Symfony par lequel le paquet appelle Apple. phil/safe-http l'enveloppe
quel qu'il soit : adresses vérifiées, réseaux privés refusés, aucune redirection, 5 secondes de silence et 10 en tout,
1 Mio au plus.
