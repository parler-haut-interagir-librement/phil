<!-- phil-dev source-sha256=bb8891eac54d1e71058be2c3f2d50a099832ffd4c02f6a5315783766e34fb370 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Dire quels acteurs le site a | Écrire un service `Application\Contract\LocalActors` et le nommer dans `local_actors` |
| Garder les abonnés | Écrire un service `Domain\Contract\FollowerStore` et le nommer dans `follower_store` |
| Traiter une réponse, un « j'aime », un partage, un signalement | Écouter `Application\Event\ActivityReceived` |
| Traiter les réponses aux pages du site | Écouter `Application\Event\ReplyReceived` |
| Dire à un membre que quelqu'un demande à le suivre | Écouter `Application\Event\FollowRequested` |
| Effacer ce qui reste d'un acteur disparu d'un autre serveur | Écouter `Application\Event\RemoteActorGone` |
| Écrire l'annonce d'une page | Écrire un service `Application\Contract\PageNotes` et le nommer dans `pages.notes` |
| Livrer autrement | Faire de `Application\Contract\DeliveryQueue` un alias de votre service, qui appelle `Deliverer::deliver()` ; s'il livre plus tard ou réessaie, il appelle `CurrentTexts::refresh()` avant chaque essai et abandonne une livraison pour laquelle il répond null |
| Lire les autres serveurs autrement | Faire un alias de `Application\Contract\RemoteActors` ou de `Application\Contract\Transport` |

## LocalActors

`byUsername()` et `byId()` renvoient un `LocalActor` : l'`Actor` que montre son document, et la clé privée PEM qui
signe ses livraisons. Un acteur qu'il ne renvoie pas n'existe pas pour le Fediverse ; l'acteur d'un membre n'est renvoyé
qu'une fois que le membre a activé la fédération.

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

Une application qui ne garde pas de clés les prend au `KeyRing`, qui les fait, les scelle et les
[remplace](publishing.md#les-clés) :

```php
$id = Address::of('https://example.com/actors/'.$username);
$key = $this->keyRing->current($id);

return new LocalActor(
    Actor::at($id, ActorType::Person, $username, $member->name, $key->publicPem, keyFragment: $key->fragment(), manuallyApprovesFollowers: $member->approvesFollowers),
    $key->privatePem,
);
```

## ActivityReceived

Son écouteur reçoit une activité dont la signature est vérifiée et dont le serveur est fédéré ; la boîte de réception a
déjà répondu `202`, ou le fera au retour de l'écouteur. Il modère l'activité — n'importe quel serveur peut en envoyer
une — et la garde, ou l'écarte.
