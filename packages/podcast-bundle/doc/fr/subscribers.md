<!-- phil-dev source-sha256=0a59d364333790c9c14102f376fe8c808574337535d10c17e0ab4570b5cbe469 -->
# Épisodes réservés aux abonnés

Un épisode dont le public est `Audience::Subscribers` est caché à toute autre personne : il n'est ni énuméré ni dans le
fil, et sa page, son audio, ses chapitres et ses transcriptions répondent 404, comme s'il n'existait pas. Deux chemins y
mènent.

## Sur le site

Le bundle demande aux voteurs de l'application, sur le balado :

```php
namespace App\Podcast;

use App\Entity\User;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Infrastructure\Security\VotersAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Podcast> */
final class ListenVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return VotersAccess::ATTRIBUTE === $attribute && $subject instanceof Podcast;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->supports($subject->slug);
    }
}
```

Sans un tel voteur, personne n'est abonné. Écrivez plutôt un `SubscriberAccess`, et nommez-le dans l'option
`subscribers`, quand la réponse ne vient pas d'un voteur.

## Dans une application de balados

Une application ne se connecte pas : chaque abonné reçoit l'adresse d'un **fil privé**, avec un jeton aléatoire de 256
bits. Il contient tous les épisodes parus, et ses fichiers s'ouvrent avec le même jeton. Réglez `private_feeds.keys`,
puis :

```php
use Phil\PodcastBundle\Application\PrivateFeeds;

$feed = $privateFeeds->issue($podcast->id, (string) $user->id);
$feed->url; // to show once, to this person only

$privateFeeds->revoke($podcast->id, (string) $user->id); // this podcast
$privateFeeds->revokeAll((string) $user->id);             // every podcast
```

- Le jeton est gardé sous forme de hachage à clé : l'adresse ne peut pas être montrée de nouveau. `issue()` en donne une
  autre, et la précédente cesse de s'ouvrir.
- Quiconque a l'adresse écoute le balado. Émettez-la d'une page qui exige une connexion et un jeton CSRF, et offrez de
  la remplacer.
- Le jeton est dans le chemin de l'adresse, donc dans les journaux d'accès de votre serveur : gardez-les privés et peu
  de temps, ou laissez-en de côté les chemins sous `/private/`.
- Le fil demande de ne pas être répertorié, par `itunes:block`, et ses réponses demandent de n'être ni indexées ni
  gardées par un cache partagé.

Quand un abonnement prend fin, révoquez le fil, ou laissez un `SubscriberStanding` le dire à chaque usage du fil :

```php
namespace App\Podcast;

use App\Repository\SubscriptionRepository;
use Phil\PodcastBundle\Application\Contract\SubscriberStanding;
use Phil\PodcastBundle\Domain\Model\Podcast;

final readonly class ActiveSubscriptions implements SubscriberStanding
{
    public function __construct(private SubscriptionRepository $subscriptions)
    {
    }

    public function isActive(Podcast $podcast, string $subscriber): bool
    {
        return $this->subscriptions->isActive($subscriber, $podcast->slug);
    }
}
```

Ce qu'une application a déjà téléchargé reste sur l'appareil de la personne.

Avec `phil/privacy-bundle`, les fils privés d'une personne sont dans l'export de ses données, et son effacement les
révoque. L'identifiant de la personne est celui donné à `issue()`.
