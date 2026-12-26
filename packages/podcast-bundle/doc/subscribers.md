# Episodes for the subscribers

An episode whose audience is `Audience::Subscribers` is hidden from everyone else: it is not listed, not in the feed,
and its page, its audio, its chapters and its transcripts answer 404, as if it did not exist. Two ways lead to it.

## On the site

The bundle asks the voters of the application, on the podcast:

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

Without such a voter, nobody is a subscriber. Write a `SubscriberAccess` instead, and name it in the option
`subscribers`, when the answer does not come from a voter.

## In a podcast application

An application does not sign in: each subscriber gets the address of a **private feed**, with a random token of 256
bits. It holds every episode that is out, and its files open with the same token. Set `private_feeds.keys`, then:

```php
use Phil\PodcastBundle\Application\PrivateFeeds;

$feed = $privateFeeds->issue($podcast->id, (string) $user->id);
$feed->url; // to show once, to this person only

$privateFeeds->revoke($podcast->id, (string) $user->id); // this podcast
$privateFeeds->revokeAll((string) $user->id);             // every podcast
```

- The token is kept as a keyed hash: the address cannot be shown again. `issue()` gives another one, and the one before
  stops opening.
- Whoever has the address hears the podcast. Issue it from a page that needs a sign-in and a CSRF token, and offer to
  replace it.
- The token is in the path of the address, so it is in the access logs of your server: keep them private and
  short-lived, or leave the path under `/private/` out of them.
- The feed asks not to be listed, with `itunes:block`, and its answers ask not to be indexed nor kept by a shared cache.

When a subscription ends, revoke the feed, or let a `SubscriberStanding` say it each time the feed is used:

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

What an application has already downloaded stays on the device of the listener.

With `phil/privacy-bundle`, the private feeds of a person are in the export of their data, and their erasure revokes
them. The identifier of the person is the one given to `issue()`.
