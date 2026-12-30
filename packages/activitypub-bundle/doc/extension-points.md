# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Say which actors the site has | Write a `Application\Contract\LocalActors` service and name it in `local_actors` |
| Keep the followers | Write a `Domain\Contract\FollowerStore` service and name it in `follower_store` |
| Handle a reply, a like, an announce, a report | Listen to `Application\Event\ActivityReceived` |
| Handle the replies to the pages of the site | Listen to `Application\Event\ReplyReceived` |
| Tell a member that someone asks to follow them | Listen to `Application\Event\FollowRequested` |
| Erase what was kept of an actor of another server that is gone | Listen to `Application\Event\RemoteActorGone` |
| Write the announcement of a page | Write an `Application\Contract\PageNotes` service and name it in `pages.notes` |
| Deliver otherwise | Alias `Application\Contract\DeliveryQueue` to your own service, which calls `Deliverer::deliver()`; if it delivers later or tries again, it calls `CurrentTexts::refresh()` before each try and drops a delivery it answers null for |
| Read other servers otherwise | Alias `Application\Contract\RemoteActors` or `Application\Contract\Transport` |

## LocalActors

`byUsername()` and `byId()` return a `LocalActor`: the `Actor` its document shows, and the PEM private key its
deliveries are signed with. An actor it does not return does not exist for the Fediverse; a member's actor is returned
only once the member turned federation on.

```php
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

final readonly class Actors implements LocalActors
{
    public function byUsername(string $username): ?LocalActor
    {
        $member = $this->members->federatedByName($username);

        return null === $member ? null : new LocalActor(
            Actor::at(Address::of('https://example.com/actors/'.$username), ActorType::Person, $username, $member->name, $member->publicKey),
            $member->privateKey,
        );
    }

    // byId() does the same from the address.
}
```

An application that keeps no keys takes them from the `KeyRing`, which makes them, seals them and
[rotates them](publishing.md#keys):

```php
$id = Address::of('https://example.com/actors/'.$username);
$key = $this->keyRing->current($id);

return new LocalActor(
    Actor::at($id, ActorType::Person, $username, $member->name, $key->publicPem, keyFragment: $key->fragment(), manuallyApprovesFollowers: $member->approvesFollowers),
    $key->privatePem,
);
```

## ActivityReceived

Its listener receives an activity whose signature is checked and whose server is federated with; the inbox has
answered `202` already, or will once the listener returns. It moderates the activity — any server can send one — and
keeps it, or drops it.
