<!-- phil-dev source-sha256=c5f1fbe9cfb7ea9f132c542f7d3f2150d2782644e9b1a7edfda60d36d90d0536 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les changements de consentement dans une base de données | Nommer une connexion Doctrine dans `phil_sms.consent_connection`, ou implémenter `Domain\Contract\ConsentStoreInterface` et nommer le service dans `phil_sms.consent_store` |
| Envoyer par un autre transport | Configurer le texter de `symfony/notifier` ; le bundle prend le `TexterInterface` quel qu'il soit |
| Réagir à un texto envoyé ou reçu | Écouter `SmsSent` ou `SmsReceived` |
| Réagir à un changement de consentement | Écouter `RecipientOptedOut` ou `RecipientOptedIn` |
| Dire quels numéros a un membre, pour `phil/privacy-bundle` | Implémenter `Application\Contract\SubjectPhones` et en faire l'alias de votre service |
| Suivre la livraison d'un texto | Écouter `DeliveryReported`, et nommer le webhook du fournisseur dans `remote_event_consumers` |

Un magasin ajoute chaque changement et n'en modifie ni n'en retire aucun : `latest()` rend le dernier changement d'un
numéro, `history()` tous, le plus ancien d'abord. Les événements partent par le service `event_dispatcher`, quand il
existe.

## Demandes d'accès et d'effacement

Avec `phil/privacy-bundle` 0.6.4 ou plus, le module `sms` donne, pour chaque numéro de la personne, chaque changement de
consentement : son statut, son instant, sa source et sa preuve, et l'heure d'envoi du message. Un effacement retire un
consentement encore valable, avec la source `Erasure`, et garde l'historique : c'est la preuve des textos déjà envoyés, et
un numéro sans enregistrement compte comme consentant. Un numéro à qui personne n'a rien demandé n'en reçoit aucun.

Les consentements sont gardés par numéro. Par défaut, seule une demande dont l'identifiant est lui-même un numéro en E.164
les trouve. Sauf si vos membres sont nommés par leur numéro, implémentez `SubjectPhones` :

```php
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(SubjectPhones::class)]
final readonly class MemberPhones implements SubjectPhones
{
    public function __construct(private Members $members)
    {
    }

    public function phonesOf(string $subject): array
    {
        $phone = $this->members->find($subject)?->phone;

        return null === $phone ? [] : [PhoneNumber::parse($phone, 'CA')];
    }
}
```

Effacez le profil du membre après ce module : sans son numéro, rien ne le relie à ses consentements.
